<?php

declare(strict_types=1);

namespace App\Module\Site\Deleter;

use App\Module\CronJob\Service\Crontab;
use App\Module\Ftp\Service\FtpUserProvisioner;
use App\Module\Site\Command\DeleteCrontabCommand;
use App\Module\Site\Entity\Domain;
use App\Module\Site\PhpFpm\PoolCreator;
use App\Module\WebServer\Nginx\Vhosts;
use App\Module\WebServer\Service\Waf;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\DeleteUserCommand;
use App\Shared\System\Command\KillUserProcessesCommand;
use Psr\Log\LoggerInterface;

class DomainDeleter
{
    public function __construct(
        private readonly CommandExecutor $commandExecutor,
        private readonly LoggerInterface $logger,
        private readonly Vhosts $vhosts,
        private readonly PoolCreator $poolCreator,
        private readonly FtpUserProvisioner $ftpUserProvisioner,
        private readonly Crontab $crontab,
    ) {
    }

    public function delete(Domain $domain): void
    {
        if (!$domain->databases()->isEmpty() || !$domain->supervisorProcesses()->isEmpty()) {
            throw new \DomainException('Önce siteye bağlı veritabanlarını ve süreçleri kaldırın.');
        }

        $this->crontab->remove($domain);

        // PHP-FPM pool
        if ($domain->phpSettings() !== null) {
            $this->poolCreator->deletePool($domain);
        }

        // Nginx vhost
        $this->vhosts->remove($domain);

        // Subdomain vhost dosyaları + sertifika dosyaları
        foreach ($domain->subdomains() as $subdomain) {
            $deleteSubVhostCommand = new DeleteFileCommand();
            $deleteSubVhostCommand->setFile(sprintf('/etc/nginx/sites-enabled/%s.conf', $subdomain->host()));

            try {
                $this->commandExecutor->execute($deleteSubVhostCommand, 10);
            } catch (\Exception $e) {
                $this->logger->error($e->getMessage());
            }

            foreach (['crt', 'key'] as $ext) {
                $deleteSubCertCommand = new DeleteFileCommand();
                $deleteSubCertCommand->setFile(sprintf('/etc/nginx/ssl-certificates/%s.%s', $subdomain->host(), $ext));

                try {
                    $this->commandExecutor->execute($deleteSubCertCommand, 10);
                } catch (\Exception $e) {
                }
            }
        }

        // SSL sertifika dosyaları
        $this->deleteCertificates($domain);

        // Basic auth dosyası
        $this->deleteBasicAuthFile($domain);

        // Bant genişliği throttle + WAF/rate-limit dosyaları
        $this->deleteThrottleAndWafFiles($domain);

        // Logrotate config
        $this->deleteLogrotateConfig($domain);

        // Crontab
        $this->deleteCrontab($domain);

        // FTP virtual user'lar (pure-ftpd)
        $this->deleteFtpUsers($domain);

        // Linux kullanıcısı
        $this->deleteSystemUser($domain);
    }

    private function deleteFtpUsers(Domain $domain): void
    {
        foreach ($domain->ftpUsers() as $ftpUser) {
            try {
                $this->ftpUserProvisioner->delete($ftpUser);
            } catch (\Exception $e) {
                $this->logger->error($e->getMessage());
            }
        }
    }

    private function deleteCertificates(Domain $domain): void
    {
        foreach (['crt', 'key'] as $ext) {
            $file = sprintf('/etc/nginx/ssl-certificates/%s.%s', $domain->getDomainName(), $ext);
            $command = new DeleteFileCommand();
            $command->setFile($file);

            try {
                $this->commandExecutor->execute($command, 10);
            } catch (\Exception $e) {
                $this->logger->error($e->getMessage());
            }
        }
    }

    private function deleteBasicAuthFile(Domain $domain): void
    {
        $command = new DeleteFileCommand();
        $command->setFile(sprintf('/etc/nginx/basic-auth/%s', $domain->getDomainName()));

        try {
            $this->commandExecutor->execute($command, 10);
        } catch (\Exception $e) {
            $this->logger->error($e->getMessage());
        }
    }

    /**
     * /etc/nginx/limits + WAF managed rules + rate-limit zone dosyaları.
     */
    private function deleteThrottleAndWafFiles(Domain $domain): void
    {
        $files = [
            sprintf('/etc/nginx/limits/%s.conf', $domain->getDomainName()),
            Waf::rulesFile($domain),
            Waf::zoneFile($domain),
        ];

        foreach ($files as $file) {
            $command = new DeleteFileCommand();
            $command->setFile($file);

            try {
                $this->commandExecutor->execute($command, 10);
            } catch (\Exception $e) {
                // dosya yoksa sorun değil
            }
        }
    }

    private function deleteLogrotateConfig(Domain $domain): void
    {
        $command = new DeleteFileCommand();
        $command->setFile(sprintf('/etc/logrotate.d/%s', $domain->user()));

        try {
            $this->commandExecutor->execute($command, 10);
        } catch (\Exception $e) {
            $this->logger->error($e->getMessage());
        }
    }

    private function deleteCrontab(Domain $domain): void
    {
        $command = new DeleteCrontabCommand();
        $command->setUserName($domain->user());

        try {
            $this->commandExecutor->execute($command, 10);
        } catch (\Exception $e) {
            // crontab yoksa hata normal
        }
    }

    private function deleteSystemUser(Domain $domain): void
    {
        // Süreçleri öldür
        $killCommand = new KillUserProcessesCommand();
        $killCommand->setUserName($domain->user());

        try {
            $this->commandExecutor->execute($killCommand, 10);
        } catch (\Exception $e) {
        }

        // Kullanıcıyı sil (home dahil)
        $deleteUserCommand = new DeleteUserCommand();
        $deleteUserCommand->setUserName($domain->user());

        $this->commandExecutor->execute($deleteUserCommand, 15);
    }
}
