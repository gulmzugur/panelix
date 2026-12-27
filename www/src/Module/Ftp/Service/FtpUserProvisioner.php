<?php

declare(strict_types=1);

namespace App\Module\Ftp\Service;

use App\Module\Ftp\Entity\FtpUser;
use App\Shared\System\Command;
use App\Shared\System\Command\ChownCommand;
use App\Shared\System\Command\CreateDirectoryCommand;
use App\Shared\System\CommandExecutor;

class FtpUserProvisioner
{
    public function __construct(private readonly CommandExecutor $commandExecutor)
    {
    }

    public function create(FtpUser $ftpUser): void
    {
        $this->validateDirectory($ftpUser);

        if (!$ftpUser->active()) {
            return;
        }

        $this->prepare($ftpUser);
        $domain = $ftpUser->domain();
        $passwordCommand = new Command();
        $passwordCommand->setName('FtpUserAdd:' . $ftpUser->user());
        $passwordCommand->setCommand(sprintf(
            '/usr/bin/printf \'%%s\\n%%s\\n\' %s %s | /usr/bin/sudo /usr/bin/pure-pw useradd %s -d %s -u %s:%s',
            escapeshellarg($ftpUser->plain()),
            escapeshellarg($ftpUser->plain()),
            escapeshellarg($ftpUser->user()),
            escapeshellarg($ftpUser->directory()),
            escapeshellarg($domain->user()),
            escapeshellarg($domain->user())
        ));
        $this->commandExecutor->execute($passwordCommand, 30);

        $this->rebuildDb();
    }

    private function prepare(FtpUser $ftpUser): void
    {
        $mkdirCommand = new CreateDirectoryCommand();
        $mkdirCommand->setDirectory($ftpUser->directory());
        $this->commandExecutor->execute($mkdirCommand, 10);

        $domain = $ftpUser->domain();

        $chownCommand = new ChownCommand();
        $chownCommand->setFile($ftpUser->directory());
        $chownCommand->setUser($domain->user());
        $chownCommand->setGroup($domain->user());
        $this->commandExecutor->execute($chownCommand, 10);
    }

    public function updateDirectory(FtpUser $ftpUser): void
    {
        $this->validateDirectory($ftpUser);
        if (!$ftpUser->active()) {
            return;
        }

        $this->prepare($ftpUser);
        $command = new Command();
        $command->setName('FtpUserDirectory:'.$ftpUser->user());
        $command->setCommand(sprintf(
            '/usr/bin/sudo /usr/bin/pure-pw usermod %s -d %s',
            escapeshellarg($ftpUser->user()),
            escapeshellarg($ftpUser->directory())
        ));
        $this->commandExecutor->execute($command, 30);
        $this->rebuildDb();
    }

    public function updatePassword(FtpUser $ftpUser): void
    {
        $passwordCommand = new Command();
        $passwordCommand->setName('FtpUserPassword:' . $ftpUser->user());
        $passwordCommand->setCommand(sprintf(
            '/usr/bin/printf \'%%s\\n%%s\\n\' %s %s | /usr/bin/sudo /usr/bin/pure-pw passwd %s',
            escapeshellarg($ftpUser->plain()),
            escapeshellarg($ftpUser->plain()),
            escapeshellarg($ftpUser->user())
        ));
        $this->commandExecutor->execute($passwordCommand, 30);

        $this->rebuildDb();
    }

    public function delete(FtpUser $ftpUser): void
    {
        if ($ftpUser->active()) {
            $this->deleteVirtualUser($ftpUser->user());
        }
    }

    public function deleteVirtualUser(string $ftpUserName): void
    {
        $deleteCommand = new Command();
        $deleteCommand->setName('FtpUserDelete:' . $ftpUserName);
        $deleteCommand->setCommand(sprintf(
            '/usr/bin/sudo /usr/bin/pure-pw userdelete %s',
            escapeshellarg($ftpUserName)
        ));

        $this->commandExecutor->execute($deleteCommand, 30);
        $this->rebuildDb();
    }

    /**
     * FTP erişim derinliği: chroot dizini domain home'unun içinde olmalı.
     */
    private function validateDirectory(FtpUser $ftpUser): void
    {
        $domain = $ftpUser->domain();

        if ($domain === null || $domain->user() === null) {
            throw new \InvalidArgumentException('FTP user requires a domain with a system user');
        }

        $domainHome = rtrim($domain->userHome(), '/');
        $directory = rtrim($ftpUser->directory(), '/');

        if ('' === $domainHome || preg_match('/[\x00-\x1f]/', $directory)
            || in_array('..', explode('/', $directory), true)
            || ($directory !== $domainHome && !str_starts_with($directory, $domainHome.'/'))) {
            throw new \InvalidArgumentException(sprintf(
                'FTP directory must be inside the domain home (%s)',
                $domainHome
            ));
        }
    }

    private function rebuildDb(): void
    {
        $mkdbCommand = new Command();
        $mkdbCommand->setName('FtpUserMkdb');
        $mkdbCommand->setCommand('/usr/bin/sudo /usr/bin/pure-pw mkdb /etc/pure-ftpd/pureftpd.pdb -f /etc/pure-ftpd/pureftpd.passwd');
        $this->commandExecutor->execute($mkdbCommand, 60);
    }
}