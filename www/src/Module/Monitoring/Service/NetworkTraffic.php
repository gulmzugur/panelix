<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use Doctrine\DBAL\Connection;

final class NetworkTraffic
{
    /** Count only observed intervals, including counter resets after a reboot. */
    public static function totals(Connection $db, \DateTimeImmutable $since): ?array
    {
        $result = $db->fetchAssociative(
            'SELECT COUNT(*) AS intervals,
                SUM(CASE WHEN rx_bytes >= rx THEN rx_bytes - rx ELSE rx_bytes END) AS received,
                SUM(CASE WHEN tx_bytes >= tx THEN tx_bytes - tx ELSE tx_bytes END) AS sent
             FROM (
                 SELECT rx_bytes, tx_bytes,
                    LAG(rx_bytes) OVER (ORDER BY created_at, id) AS rx,
                    LAG(tx_bytes) OVER (ORDER BY created_at, id) AS tx
                 FROM instance_network WHERE created_at >= ? AND created_at <= ?
             ) samples WHERE rx IS NOT NULL AND tx IS NOT NULL',
            [$since->format('Y-m-d H:i:s'), date('Y-m-d H:i:s')]
        );
        if (!$result['intervals']) {
            return null;
        }

        return ['rx' => (int) $result['received'], 'tx' => (int) $result['sent']];
    }
}
