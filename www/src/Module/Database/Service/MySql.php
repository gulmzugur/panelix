<?php

declare(strict_types=1);

namespace App\Module\Database\Service;

use App\Module\Database\Entity\Database;
use App\Module\Database\Entity\DatabaseServer;
use App\Module\Database\Entity\DatabaseUser;
use Doctrine\DBAL\Connection as DbalConnection;

/**
 * MySQL/MariaDB database + user yönetimi.
 * CREATE DATABASE / CREATE USER / GRANT ifadeleri prepared statement olmadan
 * çalıştırılamadığı için girdiler identifier-validate + quote ile korunur.
 */
class MySql
{
    public function optimize(DatabaseServer $server, string $name): bool
    {
        $connection = $this->connect($server);
        $connection->executeStatement('SET SESSION lock_wait_timeout = 3');
        $tables = $connection->fetchFirstColumn(
            "SELECT TABLE_NAME FROM information_schema.tables WHERE CAST(TABLE_SCHEMA AS BINARY) = ? AND TABLE_TYPE = 'BASE TABLE'",
            [$name]
        );
        $schema = $this->quoteIdentifier($name);
        foreach (array_chunk($tables, 32) as $batch) {
            $names = array_map(
                static fn (string $table): string => $schema.'.`'.str_replace('`', '``', $table).'`',
                $batch
            );
            $rows = $connection->fetchAllAssociative('ANALYZE LOCAL TABLE '.implode(', ', $names));
            $completed = 0;
            foreach ($rows as $row) {
                if ($row['Msg_type'] === 'status' && $row['Msg_text'] === 'OK') {
                    ++$completed;
                }
            }
            if ($completed !== count($batch)) {
                throw new \RuntimeException('ANALYZE failed.');
            }
        }

        return $tables !== [];
    }

    public function createDatabase(DatabaseServer $server, Database $database): void
    {
        $connection = $this->connect($server);
        $name = $this->quoteIdentifier($database->name());

        $connection->executeStatement(sprintf('CREATE DATABASE %s CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $name));
    }

    public function deleteDatabase(DatabaseServer $server, Database $database): void
    {
        $connection = $this->connect($server);
        $name = $this->quoteIdentifier($database->name());

        // Önce kullanıcıları düşür
        foreach ($database->users() as $user) {
            $this->deleteUser($server, $user);
        }

        $connection->executeStatement(sprintf('DROP DATABASE IF EXISTS %s', $name));
    }

    public function createUser(DatabaseServer $server, DatabaseUser $member, Database $database): void
    {
        $password = $member->plain() ?? throw new \RuntimeException('Kullanıcı parolası okunamadı.');
        $connection = $this->connect($server);
        $host = $this->memberHost($server);

        $userHost = sprintf(
            '%s@%s',
            $connection->quote($member->user()),
            $connection->quote($host)
        );

        $exists = $connection->fetchOne(
            'SELECT COUNT(*) FROM mysql.user WHERE User = ? AND Host IN (?, ?)',
            [$member->user(), '127.0.0.1', '%']
        );

        if ($exists && $member->id() === null) {
            throw new \RuntimeException('Veritabanı kullanıcısı zaten mevcut.');
        }
        if (!$exists) {
            $connection->executeStatement(
                sprintf('CREATE USER %s IDENTIFIED BY %s', $userHost, $connection->quote($password))
            );
        } else {
            $connection->executeStatement(
                sprintf('ALTER USER %s IDENTIFIED BY %s', $userHost, $connection->quote($password))
            );
        }

        $this->applyPermissions($connection, $member, $database, $host);
    }

    private function applyPermissions(DbalConnection $connection, DatabaseUser $member, Database $database, string $host): void
    {
        $dbName = $this->quoteIdentifier($database->name()) . '.*';

        if ($member->permissions() === DatabaseUser::PERMISSIONS_READ_ONLY) {
            if ($member->id() !== null) {
                $connection->executeStatement(sprintf('REVOKE ALL PRIVILEGES ON %s FROM %s@%s',
                    $dbName, $connection->quote($member->user()), $connection->quote($host)));
            }
            $privileges = 'SELECT';
        } else {
            $privileges = 'ALL PRIVILEGES';
        }

        $connection->executeStatement(sprintf(
            'GRANT %s ON %s TO %s@%s',
            $privileges,
            $dbName,
            $connection->quote($member->user()),
            $connection->quote($host)
        ));

        $connection->executeStatement('FLUSH PRIVILEGES');
    }

    public function deleteUser(DatabaseServer $server, DatabaseUser $member): void
    {
        $connection = $this->connect($server);

        $host = $this->memberHost($server);
        $connection->executeStatement(sprintf(
            'DROP USER IF EXISTS %s@%s',
            $connection->quote($member->user()),
            $connection->quote($host)
        ));

        $connection->executeStatement('FLUSH PRIVILEGES');
    }

    public function size(DatabaseServer $server, string $databaseName): int
    {
        $connection = $this->connect($server);

        $size = $connection->fetchOne(
            'SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = ?',
            [$databaseName]
        );

        return (int) $size;
    }

    private function connect(DatabaseServer $server): DbalConnection
    {
        return (new Connection($server))->connect();
    }

    /**
     * SQL identifier (database adı) — [a-z0-9_-] dışını reddeder.
     */
    private function memberHost(DatabaseServer $server): string
    {
        $local = in_array($server->host(), ['localhost', '127.0.0.1'], true);
        $bridge = $server->engine() === DatabaseServer::ENGINE_MARIADB && $server->port() === 3307 && $server->user() === 'panelix_maria';
        if ($local && $server->port() === 3306 && $server->user() === 'panelix_db') {
            $bridge = is_file('/etc/systemd/system/mysql.service') && str_contains((string) file_get_contents('/etc/systemd/system/mysql.service'), 'Panelix managed mysql');
        }

        return $local && !$bridge ? '127.0.0.1' : '%';
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $identifier)) {
            throw new \InvalidArgumentException('Invalid database identifier');
        }

        return '`' . $identifier . '`';
    }
}
