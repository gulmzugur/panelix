<?php

declare(strict_types=1);

namespace App\Module\Database\Service;

use App\Module\Database\Entity\Database;
use App\Module\Database\Entity\DatabaseServer;
use App\Module\Database\Entity\DatabaseUser;
use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\DBAL\DriverManager;

/**
 * PostgreSQL database + role yönetimi.
 */
class PostgreSql
{
    public function optimize(DatabaseServer $server, string $name): bool
    {
        $connection = $this->connect($server, $name);
        $connection->executeStatement("SET lock_timeout = '3s'");
        $connection->executeStatement("SET statement_timeout = '30s'");
        if (!$connection->fetchOne('SELECT 1 FROM pg_catalog.pg_stat_user_tables LIMIT 1')) {
            return false;
        }
        $connection->executeStatement('ANALYZE');

        return true;
    }

    public function createDatabase(DatabaseServer $server, Database $database): void
    {
        $connection = $this->connect($server);

        $exists = $connection->fetchOne('SELECT 1 FROM pg_database WHERE datname = ?', [$database->name()]);

        if ($exists) {
            throw new \RuntimeException('Veritabanı zaten mevcut.');
        }
        $name = $this->quoteIdentifier($database->name());
        $connection->executeStatement("CREATE DATABASE $name ENCODING 'UTF8'");
        $connection->executeStatement("REVOKE CONNECT ON DATABASE $name FROM PUBLIC");
    }

    public function deleteDatabase(DatabaseServer $server, Database $database): void
    {
        $connection = $this->connect($server);

        $name = $this->quoteIdentifier($database->name());
        // Aktif bağlantıları kes
        $connection->executeStatement(
            sprintf(
                "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = %s AND pid <> pg_backend_pid()",
                $connection->quote($database->name())
            )
        );

        $connection->executeStatement(
            sprintf('DROP DATABASE IF EXISTS %s', $name)
        );
        foreach ($database->users() as $user) {
            $connection->executeStatement('DROP ROLE IF EXISTS '.$this->quoteIdentifier($user->user()));
        }
    }

    public function createUser(DatabaseServer $server, DatabaseUser $member, Database $database): void
    {
        $password = $member->plain() ?? throw new \RuntimeException('Kullanıcı parolası okunamadı.');
        $connection = $this->connect($server);

        $exists = $connection->fetchOne('SELECT 1 FROM pg_roles WHERE rolname = ?', [$member->user()]);

        if ($exists && $member->id() === null) {
            throw new \RuntimeException('Veritabanı kullanıcısı zaten mevcut.');
        }
        if (!$exists) {
            $connection->executeStatement(
                sprintf(
                    'CREATE ROLE %s LOGIN PASSWORD %s',
                    $this->quoteIdentifier($member->user()),
                    $connection->quote($password)
                )
            );
        } else {
            $connection->executeStatement(
                sprintf(
                    'ALTER ROLE %s WITH LOGIN PASSWORD %s',
                    $this->quoteIdentifier($member->user()),
                    $connection->quote($password)
                )
            );
        }

        $name = $this->quoteIdentifier($database->name());
        $role = $this->quoteIdentifier($member->user());
        $target = $this->connect($server, $database->name());
        $readOnly = $member->permissions() === DatabaseUser::PERMISSIONS_READ_ONLY;
        $target->transactional(function ($target) use ($role, $name, $readOnly): void {
            $this->revoke($target, $name, $role);
            $target->executeStatement("GRANT CONNECT ON DATABASE $name TO $role");
            $schema = $readOnly ? 'USAGE' : 'USAGE, CREATE';
            $tables = $readOnly ? 'SELECT' : 'ALL PRIVILEGES';
            $target->executeStatement("GRANT $schema ON SCHEMA public TO $role");
            foreach (['TABLES', 'SEQUENCES'] as $kind) {
                $target->executeStatement("GRANT $tables ON ALL $kind IN SCHEMA public TO $role");
                $target->executeStatement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT $tables ON $kind TO $role");
            }
        });
    }

    private function revoke(DbalConnection $connection, string $name, string $role): void
    {
        $connection->executeStatement("REVOKE ALL PRIVILEGES ON DATABASE $name FROM $role");
        $connection->executeStatement("REVOKE ALL PRIVILEGES ON SCHEMA public FROM $role");
        foreach (['TABLES', 'SEQUENCES'] as $kind) {
            $connection->executeStatement("REVOKE ALL PRIVILEGES ON ALL $kind IN SCHEMA public FROM $role");
            $connection->executeStatement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON $kind FROM $role");
        }
    }

    public function deleteUser(DatabaseServer $server, DatabaseUser $member): void
    {
        $name = $member->database()->name();
        $connection = $this->connect($server, $name);
        if (!$connection->fetchOne('SELECT 1 FROM pg_roles WHERE rolname = ?', [$member->user()])) {
            return;
        }
        $role = $this->quoteIdentifier($member->user());
        $connection->transactional(function ($connection) use ($name, $role): void {
            $this->revoke($connection, $this->quoteIdentifier($name), $role);
            $connection->executeStatement("DROP ROLE $role");
        });
    }

    public function size(DatabaseServer $server, string $databaseName): int
    {
        $connection = $this->connect($server);

        $size = $connection->fetchOne('SELECT pg_database_size(?)', [$databaseName]);

        return (int) $size;
    }

    private function connect(DatabaseServer $server, string $name = 'postgres'): DbalConnection
    {
        $params = [
            'host' => $server->host(),
            'port' => $server->port() ?: 5432,
            'user' => $server->user(),
            'password' => $server->plain(),
            'dbname' => $name,
            'driver' => 'pdo_pgsql',
        ];

        return DriverManager::getConnection($params);
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $identifier)) {
            throw new \InvalidArgumentException('Invalid database identifier');
        }

        return '"' . $identifier . '"';
    }
}
