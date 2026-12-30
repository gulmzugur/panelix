<?php

declare(strict_types=1);

namespace App\Module\Site\Service;

use Doctrine\DBAL\Connection;

final class Ports
{
    private const RESERVED = [3306, 3307, 5432, 6379, 8085, 8443, 9000, 27017];

    public static function check(Connection $db, int $port, ?int $domainId = null): void
    {
        if ($port < 1024 || $port > 65535 || in_array($port, self::RESERVED, true)
            || self::used($db, $port) || isset(self::active($db, $domainId)[$port])
        ) {
            throw new \InvalidArgumentException('Geçersiz, ayrılmış veya kullanımda olan port.');
        }
    }

    public static function pool(Connection $db): int
    {
        $used = self::active($db);
        $ports = $db->iterateColumn(<<<'SQL'
            SELECT pool_port FROM php_settings WHERE pool_port >= 9000
            UNION ALL SELECT port FROM nodejs_settings WHERE port >= 9000
            UNION ALL SELECT port FROM python_settings WHERE port >= 9000
            UNION ALL SELECT go_port FROM domain WHERE go_port >= 9000
            SQL);
        foreach ($ports as $port) {
            $used[(int) $port] = true;
        }

        for ($port = 9000; $port <= 65535; ++$port) {
            if (!isset($used[$port])) {
                return $port;
            }
        }

        throw new \RuntimeException('PHP-FPM için boş port bulunamadı.');
    }

    /** @return array<int, true> */
    private static function active(Connection $db, ?int $domainId = null): array
    {
        // The old port stays live until the next deployment.
        $ports = [];
        $rows = $db->iterateKeyValue('SELECT id, runtime_options FROM domain WHERE runtime_options IS NOT NULL');
        foreach ($rows as $id => $options) {
            if ((int) $id === $domainId) {
                continue;
            }
            $runtime = json_decode($options, true, 512, JSON_THROW_ON_ERROR);
            if (isset($runtime['activePort'])) {
                $ports[(int) $runtime['activePort']] = true;
            }
        }

        return $ports;
    }

    private static function used(Connection $db, int $port): bool
    {
        return (bool) $db->fetchOne(<<<'SQL'
            SELECT EXISTS(SELECT 1 FROM domain WHERE go_port = :port)
                OR EXISTS(SELECT 1 FROM nodejs_settings WHERE port = :port)
                OR EXISTS(SELECT 1 FROM python_settings WHERE port = :port)
                OR EXISTS(SELECT 1 FROM php_settings WHERE pool_port = :port)
            SQL, ['port' => $port]);
    }
}
