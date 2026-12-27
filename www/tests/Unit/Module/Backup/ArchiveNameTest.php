<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Backup;

use App\Module\Account\Entity\Account;
use App\Module\Backup\Service\ArchiveName;
use App\Module\Site\Entity\Domain;
use PHPUnit\Framework\TestCase;

final class ArchiveNameTest extends TestCase
{
    public function testRetentionOnlyExpiresOlderArchivesWithinTheSelectedDirectoryAndOwnership(): void
    {
        $owner = new Account();
        $site = new Domain();
        $site->setDomainName('example.org');
        $owner->addDomain($site);
        $prefix = 'example.org_'.$owner->uuid().'_'.$site->uuid().'_';
        $old = $prefix.'2025-12-31_23-59-59.tar.gz';
        $new = $prefix.'2026-01-01_00-00-00.tar.gz';
        $files = [
            'daily/'.$old,
            'weekly/'.$old,
            'daily/'.$new,
            'daily/'.$old.'.partial',
            'daily/example.org_2024-01-01_00-00-00.tar.gz',
            'daily/'.str_replace($site->uuid(), (new Domain())->uuid(), $old),
        ];

        self::assertSame(['daily/'.$old], ArchiveName::expired($site, $files, 1, 'daily/'));
        self::assertSame([], ArchiveName::expired($site, $files, 0, 'daily/'));
        self::assertTrue(ArchiveName::belongs($site, $new));

        $site->setAccount(new Account());
        self::assertFalse(ArchiveName::belongs($site, $new));
        self::assertSame([], ArchiveName::expired($site, $files, 1, 'daily/'));
    }

    public function testInvalidSiteNameCannotBecomeAnArchivePath(): void
    {
        $site = new Domain();
        $site->setDomainName('../other');

        $this->expectException(\InvalidArgumentException::class);
        ArchiveName::prefix($site);
    }
}
