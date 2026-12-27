<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Ftp;

use App\Module\Ftp\Entity\FtpUser;
use App\Module\Ftp\Service\FtpUserProvisioner;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use PHPUnit\Framework\TestCase;

final class ProvisionerTest extends TestCase
{
    public function testDirectoryUpdateKeepsExistingUser(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $commands = [];
        $executor->method('execute')->willReturnCallback(static function (Command $command) use (&$commands): void {
            $commands[] = $command->name();
        });
        $service = new FtpUserProvisioner($executor);
        $service->updateDirectory($this->member('/home/site/files'));

        self::assertContains('FtpUserDirectory:demo', $commands);
        self::assertNotContains('FtpUserAdd:demo', $commands);
        self::assertSame('FtpUserMkdb', end($commands));
    }

    public function testInactiveUserIsNotProvisioned(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::never())->method('execute');
        $member = $this->member('/home/site');
        $member->setIsActive(false);
        $service = new FtpUserProvisioner($executor);
        $service->create($member);
        $service->updateDirectory($member);
        $service->delete($member);
    }

    public function testFailedDeletionReachesCaller(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::once())->method('execute')->willThrowException(new \RuntimeException('Unavailable'));
        $this->expectException(\RuntimeException::class);
        (new FtpUserProvisioner($executor))->delete($this->member('/home/site'));
    }

    public function testDirectoryMustBelongToSite(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::never())->method('execute');
        $this->expectException(\InvalidArgumentException::class);
        (new FtpUserProvisioner($executor))->updateDirectory($this->member('/home/other/files'));
    }

    private function member(string $directory): FtpUser
    {
        $site = new Domain();
        $site->setUser('site');
        $member = new FtpUser();
        $member->setDomain($site);
        $member->setDirectory($directory);
        $member->setUserName('demo');

        return $member;
    }
}
