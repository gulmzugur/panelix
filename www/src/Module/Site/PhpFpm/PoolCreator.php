<?php

declare(strict_types=1);

namespace App\Module\Site\PhpFpm;

use App\Module\Site\Entity\Domain;
use App\Module\Site\Service\Ports;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\ServiceReloadCommand;
use App\Shared\System\Command\ServiceRestartCommand;
use App\Shared\System\Command\WriteFileCommand;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * PHP-FPM pool yönetimi.
 * pool dosyası /etc/php/<version>/fpm/pool.d/<domain>.conf, TCP port.
 */
class PoolCreator
{
    public function __construct(
        private readonly CommandExecutor $commandExecutor,
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function nextPoolPort(): int
    {
        return Ports::pool($this->entityManager->getConnection());
    }

    public function createPool(Domain $domain): void
    {
        $phpSettings = $domain->phpSettings();

        if ($phpSettings === null) {
            throw new \RuntimeException('PhpSettings is required to create a pool');
        }

        $file = sprintf(
            '/etc/php/%s/fpm/pool.d/%s.conf',
            $phpSettings->phpVersion(),
            $domain->getDomainName()
        );

        $opcache = $phpSettings->opcacheEnable() ? 'on' : 'off';
        $template = <<<EOT
[{$domain->getDomainName()}]
listen = 127.0.0.1:{$phpSettings->poolPort()}
user = {$domain->user()}
group = {$domain->user()}
listen.allowed_clients = 127.0.0.1
pm = ondemand
pm.max_children = {$phpSettings->pmMaxChildren()}
pm.process_idle_timeout = {$phpSettings->pmProcessIdleTimeout()}s
pm.max_requests = {$phpSettings->pmMaxRequests()}
listen.backlog = 65535
pm.status_path = /status
request_terminate_timeout = 7200s
rlimit_files = 131072
rlimit_core = unlimited
catch_workers_output = yes
php_admin_value[error_log] = {$domain->userHome()}/logs/php/error.log
php_admin_flag[log_errors] = on
php_admin_flag[opcache.enable] = {$opcache}
php_admin_value[memory_limit] = {$phpSettings->memoryLimit()}
php_admin_value[max_execution_time] = {$phpSettings->maxExecutionTime()}
php_admin_value[post_max_size] = {$phpSettings->postMaxSize()}
php_admin_value[upload_max_filesize] = {$phpSettings->uploadMaxFileSize()}

EOT;

        $writeFileCommand = new WriteFileCommand();
        $writeFileCommand->setFile($file);
        $writeFileCommand->setContent($template);
        $this->commandExecutor->execute($writeFileCommand, 20);

        $this->reload($phpSettings->phpVersion());
    }

    /**
     * Pool dosyasını yeniden yazar (createPool ile birebir — dosya her zaman tam içerik).
     */
    public function updatePool(Domain $domain): void
    {
        $this->createPool($domain);
    }

    public function deletePool(Domain $domain): void
    {
        $phpSettings = $domain->phpSettings();

        if ($phpSettings === null) {
            return;
        }

        $file = sprintf(
            '/etc/php/%s/fpm/pool.d/%s.conf',
            $phpSettings->phpVersion(),
            $domain->getDomainName()
        );

        $deleteFileCommand = new DeleteFileCommand();
        $deleteFileCommand->setFile($file);
        try {
            $this->commandExecutor->execute($deleteFileCommand, 10);
        } catch (\Exception $e) {
            $this->logger->error($e->getMessage());
        }

        $this->reload($phpSettings->phpVersion());
    }

    public function reload(string $phpVersion): void
    {
        $serviceReloadCommand = new ServiceReloadCommand();
        $serviceReloadCommand->setService(sprintf('php%s-fpm', $phpVersion));
        try {
            $this->commandExecutor->execute($serviceReloadCommand, 30);
        } catch (\Exception $e) {
            // reload başarısızsa restart dene
            $serviceRestartCommand = new ServiceRestartCommand();
            $serviceRestartCommand->setService(sprintf('php%s-fpm', $phpVersion));
            $this->commandExecutor->execute($serviceRestartCommand, 30);
        }
    }
}
