<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\DatabaseServer;

final class ImportDatabaseDumpCommand extends DumpCommand
{
    public function command(): string
    {
        if (!$this->command) {
            $databaseServer = $this->server();

            // PostgreSQL: psql
            if ($databaseServer->engine() === DatabaseServer::ENGINE_POSTGRESQL) {
                $this->command = sprintf(
                    '/usr/bin/sudo /usr/bin/psql --host=%s --port=%s --username=%s --set=ON_ERROR_STOP=on %s < %s',
                    escapeshellarg($databaseServer->host()),
                    (int) $databaseServer->port(),
                    escapeshellarg($databaseServer->user()),
                    escapeshellarg($this->database()),
                    escapeshellarg($this->dumpFile())
                );

                return $this->command;
            }

            $this->command = sprintf(
                '/usr/bin/sudo /usr/bin/mysql --defaults-extra-file=%s %s < %s',
                escapeshellarg($this->credentials()),
                escapeshellarg($this->database()),
                escapeshellarg($this->dumpFile())
            );
        }

        return $this->command;
    }
}
