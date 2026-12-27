<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Backup;

use App\Module\Backup\Entity\BackupTarget;
use PHPUnit\Framework\TestCase;

final class BackupTargetTest extends TestCase
{
    public function testOnlyConnectionChangesInvalidateTheLastCheck(): void
    {
        $target = BackupTarget::sftp('Daily', 'backup.test', 22, 'panel', '/data/');
        $id = $target->uuid();
        $target->checked = 1234;
        $target->reachable = true;

        $target->update(BackupTarget::sftp('Nightly', 'backup.test', 22, 'panel', '/data'));
        self::assertSame('Nightly', $target->name);
        self::assertSame(1234, $target->checked);
        self::assertTrue($target->reachable);

        $target->update(BackupTarget::sftp('Nightly', 'backup.test', 2222, 'panel', '/data'));
        self::assertSame($id, $target->uuid());
        self::assertSame(2222, $target->setting('sftpPort'));
        self::assertNull($target->checked);
        self::assertNull($target->reachable);
    }

    /** @dataProvider invalidDestinations */
    public function testInvalidSftpDestinationsAreRejected(int $port, string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BackupTarget::sftp('Daily', 'backup.test', $port, 'panel', $path);
    }

    public static function invalidDestinations(): iterable
    {
        yield 'relative directory' => [22, 'daily'];
        yield 'parent traversal' => [22, '/data/../other'];
        yield 'root directory' => [22, '/'];
        yield 'zero port' => [0, '/data'];
        yield 'overflowing port' => [65536, '/data'];
    }
}
