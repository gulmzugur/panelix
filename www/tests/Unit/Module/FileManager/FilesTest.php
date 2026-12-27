<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\FileManager;

use App\Module\Account\Entity\Account;
use App\Module\FileManager\Service\Files;
use App\Module\Site\Entity\Domain;
use PHPUnit\Framework\TestCase;

final class FilesTest extends TestCase
{
    public function testFileResolutionIsBoundToSite(): void
    {
        $domain = new Domain();
        $domain->setUser('site');
        $files = new Files($this->createMock(\App\Shared\System\CommandExecutor::class));
        self::assertSame('/home/site/a.txt', $files->resolve($domain, 'dir/../a.txt'));
        $owner = new Account();
        $owner->setName('Acme Ltd');
        $domain->setAccount($owner);
        $home = '/home/acme-ltd/site';
        self::assertSame($home, $files->resolve($domain, '/'));
        self::assertSame($home.'/a.txt', $files->resolve($domain, '~/dir/../a.txt'));
        self::assertSame($home.'/a.txt', $files->resolve($domain, $home.'//./a.txt'));
        foreach (['../other', '/home/site2', '/etc/passwd', '/home/site/../../etc', $home.'2', '../site', $home.'/../site', "a\0b"] as $path) {
            try {
                $files->resolve($domain, $path);
                self::fail('Unexpected path outside home');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testArchiveSelectionIsValidatedBeforeRunningCommands(): void
    {
        $site = new Domain();
        $site->setUser('site');
        $executor = $this->createMock(\App\Shared\System\CommandExecutor::class);
        $executor->expects(self::never())->method('execute');
        $files = new Files($executor);
        foreach ([[], ['a', 'nested/b'], ['a', '../b'], ['a', 'output.zip'], ['a', []]] as $paths) {
            try {
                $files->zipSelection($site, $paths, 'output.zip');
                self::fail('Invalid selection accepted');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        $files->extractZip($site, 'archive.zip', "invalid\0folder");
    }

    public function testTransfersRejectTheHomeAndNestedDestinationsBeforeRunningCommands(): void
    {
        $site = new Domain();
        $site->setUser('site');
        $executor = $this->createMock(\App\Shared\System\CommandExecutor::class);
        $executor->expects(self::never())->method('execute');
        $files = new Files($executor);
        foreach (['copy', 'rename'] as $method) {
            foreach ([['/', 'other'], ['folder', '/'], ['folder', 'folder/sub'], ['folder', './folder']] as [$from, $to]) {
                try {
                    $files->$method($site, $from, $to);
                    self::fail('Invalid transfer accepted');
                } catch (\InvalidArgumentException) {
                    self::addToAssertionCount(1);
                }
            }
        }

        $this->expectException(\InvalidArgumentException::class);
        $files->delete($site, 'folder/..', true);
    }
}
