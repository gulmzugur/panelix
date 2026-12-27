<?php

declare(strict_types=1);

namespace App\Module\Ssh\Service;

use App\Module\Ssh\Entity\SshUser;
use App\Shared\System\Command\ChangeUserPasswordCommand;
use App\Shared\System\Command\ChmodCommand;
use App\Shared\System\Command\ChownCommand;
use App\Shared\System\Command\CreateDirectoryCommand;
use App\Shared\System\Command\CreateUserCommand;
use App\Shared\System\Command\DeleteUserCommand;
use App\Shared\System\Command\KillUserProcessesCommand;
use App\Shared\System\Command\WriteFileCommand;
use App\Shared\System\Command\UsermodGroupCommand;
use App\Shared\System\CommandExecutor;

/**
 * Account-scoped SSH kullanıcısı (reseller modeli).
 *
 * Sistemde:
 *   - home: /home/<account>/<ssh-user> (hesap dizini altında)
 *   - hesabın domain site user gruplarına üye → domain dizinlerine erişim
 *     (750 → group r-x: okur/gezer; yazma site user'da kalır)
 *   - hesap dışındaki dizinlere erişimi yoktur (grup üyeliği yalnızca
 *     kendi hesabının site user'larına verilir)
 */
class SshUserProvisioner
{
    public function __construct(private readonly CommandExecutor $commandExecutor)
    {
    }

    public function create(SshUser $sshUser): void
    {
        $homeDirectory = $sshUser->home();

        // Hesap baz dizini (/home/<account>) — useradd -m üst dizinleri oluşturmaz
        $accountDirCommand = new CreateDirectoryCommand();
        $accountDirCommand->setDirectory(dirname($homeDirectory));
        $this->commandExecutor->execute($accountDirCommand, 10);

        // Linux user
        $createUserCommand = new CreateUserCommand();
        $createUserCommand->setUserName($sshUser->user());
        $createUserCommand->setHomeDirectory($homeDirectory);
        $createUserCommand->setShell('/bin/bash');
        $this->commandExecutor->execute($createUserCommand, 10);

        $this->updateKeys($sshUser);
        $this->updatePassword($sshUser);

        // İzinler
        $chownCommand = new ChownCommand();
        $chownCommand->setFile($homeDirectory);
        $chownCommand->setUser($sshUser->user());
        $chownCommand->setGroup($sshUser->user());
        $chownCommand->setRecursive(true);
        $this->commandExecutor->execute($chownCommand, 10);

        $chmodCommand = new ChmodCommand();
        $chmodCommand->setFile($homeDirectory);
        $chmodCommand->setPermissions('750');
        $this->commandExecutor->execute($chmodCommand, 10);

        // Hesap dizinlerine erişim: hesabın domain site user gruplarına ekle
        $this->grantDomainAccess($sshUser);
    }

    public function updateKeys(SshUser $sshUser): void
    {
        if (!$sshUser->keys()) {
            return;
        }

        $homeDirectory = $sshUser->home();
        $createSshDirCommand = new CreateDirectoryCommand();
        $createSshDirCommand->setDirectory($homeDirectory . '/.ssh');
        $this->commandExecutor->execute($createSshDirCommand, 10);

        $writeKeysCommand = new WriteFileCommand();
        $writeKeysCommand->setFile($homeDirectory . '/.ssh/authorized_keys');
        $writeKeysCommand->setContent($sshUser->keys());
        $this->commandExecutor->execute($writeKeysCommand, 10);

        $chmodSshCommand = new ChmodCommand();
        $chmodSshCommand->setFile($homeDirectory . '/.ssh');
        $chmodSshCommand->setPermissions('700');
        $this->commandExecutor->execute($chmodSshCommand, 10);

        $chmodKeysCommand = new ChmodCommand();
        $chmodKeysCommand->setFile($homeDirectory . '/.ssh/authorized_keys');
        $chmodKeysCommand->setPermissions('600');
        $this->commandExecutor->execute($chmodKeysCommand, 10);

        $chownSshCommand = new ChownCommand();
        $chownSshCommand->setFile($homeDirectory . '/.ssh');
        $chownSshCommand->setUser($sshUser->user());
        $chownSshCommand->setGroup($sshUser->user());
        $chownSshCommand->setRecursive(true);
        $this->commandExecutor->execute($chownSshCommand, 10);
    }

    public function updatePassword(SshUser $sshUser): void
    {
        $password = $sshUser->plain();
        if (null === $password) {
            return;
        }

        $command = new ChangeUserPasswordCommand();
        $command->setUserName($sshUser->user());
        $command->setPassword($password);
        $this->commandExecutor->execute($command, 10);
    }

    /**
     * Hesap domain'lerinde yetkiyi (grup üyeliğini) verir/yeniler.
     * Domain oluşturulduktan sonra da çağrılır.
     */
    public function grantDomainAccess(SshUser $sshUser): void
    {
        $account = $sshUser->account();

        if ($account === null) {
            return;
        }

        foreach ($account->domains() as $domain) {
            if ($domain->user() === null) {
                continue;
            }

            $usermodCommand = new UsermodGroupCommand();
            $usermodCommand->setGroups([$domain->user()]);
            $usermodCommand->setUserName($sshUser->user());
            $this->commandExecutor->execute($usermodCommand, 10);
        }
    }

    public function delete(SshUser $sshUser): void
    {
        // Süreçleri öldür
        $killCommand = new KillUserProcessesCommand();
        $killCommand->setUserName($sshUser->user());

        try {
            $this->commandExecutor->execute($killCommand, 10);
        } catch (\Exception $e) {
        }

        // Kullanıcıyı sil (home dahil: userdel -r /home/<account>/<ssh-user>)
        $deleteUserCommand = new DeleteUserCommand();
        $deleteUserCommand->setUserName($sshUser->user());
        $this->commandExecutor->execute($deleteUserCommand, 15);
    }
}