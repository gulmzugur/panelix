<?php

declare(strict_types=1);

namespace App\Module\Database\Service;

use App\Module\Database\Entity\DatabaseServer;
use Doctrine\DBAL\Connection as DoctrineConnection;
use Doctrine\DBAL\DriverManager;

/**
 * DatabaseServer entity üzerinden DBAL bağlantısı üretir.
 */
final class Connection
{
    private ?DoctrineConnection $connection = null;

    public function __construct(private readonly DatabaseServer $server)
    {
    }

    public function connect(int $timeout = 10): DoctrineConnection
    {
        if ($this->connection !== null) {
            return $this->connection;
        }

        $params = [
            'host' => $this->server->host(),
            'port' => $this->server->port(),
            'user' => $this->server->user(),
            'password' => $this->server->plain(),
            'dbname' => 'mysql',
            'driver' => 'pdo_mysql',
            'driverOptions' => [
                \PDO::ATTR_TIMEOUT => $timeout,
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ],
        ];

        $this->connection = DriverManager::getConnection($params);

        return $this->connection;
    }

    public function disconnect(): void
    {
        if ($this->connection !== null) {
            $this->connection->close();
            $this->connection = null;
        }
    }
}