<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\DatabaseServer;

final class CreateDatabaseDumpCommand extends DumpCommand
{
    public function command(): string
    {
        if (!$this->command) {
            $databaseServer = $this->server();

            // PostgreSQL: pg_dump
            if ($databaseServer->engine() === DatabaseServer::ENGINE_POSTGRESQL) {
                $this->command = sprintf(
                    '/usr/bin/sudo /usr/bin/pg_dump --host=%s --port=%s --username=%s --no-password --format=plain %s > %s',
                    escapeshellarg($databaseServer->host()),
                    (int) $databaseServer->port(),
                    escapeshellarg($databaseServer->user()),
                    escapeshellarg($this->database()),
                    escapeshellarg($this->dumpFile())
                );

                return $this->command;
            }

            $this->command = sprintf(
                '/usr/bin/sudo /usr/bin/mysqldump --defaults-extra-file=%s --single-transaction --routines --triggers --events %s > %s',
                escapeshellarg($this->credentials()),
                escapeshellarg($this->database()),
                escapeshellarg($this->dumpFile())
            );
        }

        return $this->command;
    }
}
