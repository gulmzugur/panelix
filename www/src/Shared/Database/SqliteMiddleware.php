<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Platforms\SqlitePlatform;

final class SqliteMiddleware implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        if (!$driver->getDatabasePlatform() instanceof SqlitePlatform) {
            return $driver;
        }

        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Driver\Connection
            {
                $connection = parent::connect($params);
                // Yabancı anahtarlar ve kilit bekleme süresi her bağlantıda yeniden ayarlanır.
                $connection->exec('PRAGMA busy_timeout = 5000');
                $connection->exec('PRAGMA foreign_keys = ON');
                $connection->exec('PRAGMA journal_mode = WAL');
                $connection->exec('PRAGMA synchronous = NORMAL');
                $connection->exec('PRAGMA secure_delete = ON');

                return $connection;
            }
        };
    }
}
