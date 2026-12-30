<?php

declare(strict_types=1);

namespace App\Module\Site\Creator;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;
use App\Module\Site\PhpFpm\PoolCreator;
use App\Module\Site\Service\Ports;
use App\Module\WebServer\Nginx\Vhosts;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Domain oluşturma şablonu (template method):
 * alt sınıflar entity'yi kurar; buradaki yardımcılar Linux user, home dizin
 * yapısı, izinler ve FPM settings oluşturur. Sistem tarafı hata verirse
 * controller/CLI DB kaydını silmekle sorumludur (persist + rollback deseni).
 */
abstract class AbstractDomainCreator
{
    public function __construct(
        protected readonly EntityManagerInterface $entityManager,
        protected readonly CommandExecutor $commandExecutor,
        protected readonly LoggerInterface $logger,
        protected readonly PoolCreator $phpFpm,
        protected readonly Vhosts $nginx,
    ) {
    }

    protected function assertPortAvailable(int $port): void
    {
        Ports::check($this->entityManager->getConnection(), $port);
        $socket = @stream_socket_server('tcp://127.0.0.1:'.$port);
        if (!$socket) {
            throw new \InvalidArgumentException('Port kullanımda.');
        }
        fclose($socket);
    }

    /**
     * Domain user için Linux kullanıcısı oluşturur ve ev dizinini hazırlar.
     */
    protected function createSystemUser(Domain $domain, string $password): void
    {
        $homeDirectory = $domain->userHome();

        // 0. Hesap baz dizini (/home/<account>) — useradd -m üst dizinleri oluşturmaz
        $accountDirCommand = new \App\Shared\System\Command\CreateDirectoryCommand();
        $accountDirCommand->setDirectory(dirname($homeDirectory));
        $this->commandExecutor->execute($accountDirCommand, 10);

        // 1. Linux user'ı oluştur
        $createUserCommand = new \App\Shared\System\Command\CreateUserCommand();
        $createUserCommand->setUserName($domain->user());
        $createUserCommand->setHomeDirectory($homeDirectory);
        $createUserCommand->setShell('/bin/bash');
        $this->commandExecutor->execute($createUserCommand, 10);

        // 2. Parola
        if ($password !== '') {
            $changePasswordCommand = new \App\Shared\System\Command\ChangeUserPasswordCommand();
            $changePasswordCommand->setUserName($domain->user());
            $changePasswordCommand->setPassword($password);
            $this->commandExecutor->execute($changePasswordCommand, 10);
        }

        // 3. htdocs ve logs dizinleri
        $dirs = [
            sprintf('%s/htdocs/%s', $homeDirectory, $domain->root()),
            sprintf('%s/logs/nginx', $homeDirectory),
            sprintf('%s/logs/php', $homeDirectory),
            sprintf('%s/backups', $homeDirectory),
            sprintf('%s/tmp', $homeDirectory),
        ];

        foreach ($dirs as $dir) {
            $createDirCommand = new \App\Shared\System\Command\CreateDirectoryCommand();
            $createDirCommand->setDirectory($dir);
            $this->commandExecutor->execute($createDirCommand, 10);
        }

        // 4. İzinler
        $chownCommand = new \App\Shared\System\Command\ChownCommand();
        $chownCommand->setFile($homeDirectory);
        $chownCommand->setUser($domain->user());
        $chownCommand->setGroup($domain->user());
        $chownCommand->setRecursive(true);
        $this->commandExecutor->execute($chownCommand, 10);

        $chmodCommand = new \App\Shared\System\Command\ChmodCommand();
        $chmodCommand->setFile($homeDirectory);
        $chmodCommand->setPermissions('750');
        $this->commandExecutor->execute($chmodCommand, 10);

        $webGroup = new \App\Shared\System\Command\UsermodGroupCommand();
        $webGroup->setUserName('www-data');
        $webGroup->setGroups([$domain->user()]);
        $this->commandExecutor->execute($webGroup, 10);

        // 5. SSH keys varsa authorized_keys yaz
        if ($domain->keys()) {
            $createSshDirCommand = new \App\Shared\System\Command\CreateDirectoryCommand();
            $createSshDirCommand->setDirectory($homeDirectory . '/.ssh');
            $this->commandExecutor->execute($createSshDirCommand, 10);

            $writeKeysCommand = new \App\Shared\System\Command\WriteFileCommand();
            $writeKeysCommand->setFile($homeDirectory . '/.ssh/authorized_keys');
            $writeKeysCommand->setContent($domain->keys());
            $this->commandExecutor->execute($writeKeysCommand, 10);

            $chmodSshCommand = new \App\Shared\System\Command\ChmodCommand();
            $chmodSshCommand->setFile($homeDirectory . '/.ssh');
            $chmodSshCommand->setPermissions('700');
            $this->commandExecutor->execute($chmodSshCommand, 10);

            $chmodKeysCommand = new \App\Shared\System\Command\ChmodCommand();
            $chmodKeysCommand->setFile($homeDirectory . '/.ssh/authorized_keys');
            $chmodKeysCommand->setPermissions('600');
            $this->commandExecutor->execute($chmodKeysCommand, 10);

            $chownSshCommand = new \App\Shared\System\Command\ChownCommand();
            $chownSshCommand->setFile($homeDirectory . '/.ssh');
            $chownSshCommand->setUser($domain->user());
            $chownSshCommand->setGroup($domain->user());
            $chownSshCommand->setRecursive(true);
            $this->commandExecutor->execute($chownSshCommand, 10);
        }

        // 6. Hesabın SSH kullanıcılarını (reseller) yeni site user grubuna ekle
        $account = $domain->account();

        if ($account !== null) {
            foreach ($account->sshUsers() as $sshUser) {
                $usermodCommand = new \App\Shared\System\Command\UsermodGroupCommand();
                $usermodCommand->setGroups([$domain->user()]);
                $usermodCommand->setUserName($sshUser->user());

                try {
                    $this->commandExecutor->execute($usermodCommand, 10);
                } catch (\Exception $e) {
                    // SSH kullanıcısı sistemde yoksa domain oluşturmayı bloklamaz
                }
            }
        }
    }

    /**
     * PHP domain için FPM pool ve PhpSettings kaydı.
     */
    protected function createPhpSettings(Domain $domain, string $phpVersion): void
    {
        $poolPort = $this->phpFpm->nextPoolPort();
        $phpSettings = new \App\Module\Site\Entity\PhpSettings();
        $phpSettings->setPhpVersion($phpVersion);
        $phpSettings->setPoolPort($poolPort);
        $phpSettings->setDomain($domain);
        $domain->setPhpSettings($phpSettings);
    }

    /**
     * Linux user adı üretir.
     */
    protected function generateSystemUserName(Account $account, string $domainName): string
    {
        $base = str_replace(['.', '-'], ['', ''], strtolower(explode('.', $domainName)[0]));
        $userName = substr($base, 0, 28);

        if (strlen($userName) < 3) {
            $userName .= substr(md5(uniqid()), 0, 4);
        }

        if (!preg_match('/^[a-z]/D', $userName)) {
            $userName = 's'.substr($userName, 0, 27);
        }
        if (!function_exists('posix_getpwnam')) {
            throw new \RuntimeException('POSIX kullanıcı denetimi kullanılamıyor.');
        }
        $home = '/home/'.$account->directory().'/'.$domainName;
        if (file_exists($home) || is_link($home)) {
            throw new \DomainException('Site dizini zaten var. Mevcut dosyaları kontrol edin.');
        }
        for ($i = 0; $i < 1000; ++$i) {
            $candidate = $userName.($i ?: '');
            if (!posix_getpwnam($candidate) && !posix_getgrnam($candidate)) {
                return $candidate;
            }
        }
        throw new \RuntimeException('Boş sistem kullanıcısı bulunamadı.');
    }

    abstract public function create(Account $account, array $data): Domain;
}