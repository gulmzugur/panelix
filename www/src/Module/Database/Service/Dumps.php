<?php

declare(strict_types=1);

namespace App\Module\Database\Service;

use App\Module\Database\Command\CreateDatabaseDumpCommand;
use App\Module\Database\Command\DumpCommand;
use App\Module\Database\Command\ImportDatabaseDumpCommand;
use App\Module\Database\Entity\Database;
use App\Module\Database\Entity\DatabaseServer;
use App\Shared\System\CommandExecutor;

final class Dumps
{
    public function __construct(private readonly CommandExecutor $executor)
    {
    }

    public function export(Database $database, string $file, int $timeout): void
    {
        $this->execute(new CreateDatabaseDumpCommand(), $database, $file, $timeout);
    }

    public function import(Database $database, string $file): void
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new \InvalidArgumentException('SQL dosyası okunamıyor.');
        }

        $this->execute(new ImportDatabaseDumpCommand(), $database, realpath($file), 1800);
    }

    private function execute(DumpCommand $command, Database $database, string $file, int $timeout): void
    {
        $server = $database->server();
        if (!$server?->active() || !in_array($server->engine(), [
            DatabaseServer::ENGINE_MYSQL,
            DatabaseServer::ENGINE_MARIADB,
            DatabaseServer::ENGINE_POSTGRESQL,
        ], true)) {
            throw new \RuntimeException('SQL aktarımı için uygun bir sunucu bulunamadı.');
        }

        $command->setDatabaseServer($server);
        $command->setDatabase($database->name());
        $command->setDumpFile($file);
        try {
            $this->executor->execute($command, $timeout);
        } finally {
            $command->cleanup();
        }
    }
}
