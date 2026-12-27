<?php

declare(strict_types=1);

namespace App\Module\Mail\Service;

/** Summarize only delivery events in the log sample supplied for this mail domain. */
final class DeliverySummary
{
    public static function fromRows(array $rows, int $days, \DateTimeImmutable $now): array
    {
        $days = $days === 30 ? 30 : 7;
        $first = $now->setTime(0, 0)->modify('-'.($days - 1).' days');
        $daily = [];
        for ($day = $first; $day <= $now; $day = $day->modify('+1 day')) {
            $daily[$day->format('Y-m-d')] = ['sent' => 0, 'received' => 0];
        }
        $totals = ['delivered' => 0, 'delayed' => 0, 'rejected' => 0, 'bounced' => 0];
        $observed = false;
        foreach ($rows as $row) {
            $line = $row['msg'];
            $date = self::dateOf($line, $now);
            if (!isset($daily[$date])) {
                continue;
            }
            $observed = true;
            if (preg_match('/\bstatus=bounced\b/i', $line)) {
                ++$totals['bounced'];
            } elseif (preg_match('/\bstatus=deferred\b/i', $line)) {
                ++$totals['delayed'];
            } elseif (preg_match('/\b(?:reject|blocked):/i', $line)) {
                ++$totals['rejected'];
            } elseif (preg_match('/\bstatus=(?:sent|delivered)\b/i', $line) && in_array($row['direction'], ['Gelen', 'Giden'], true)) {
                ++$daily[$date][$row['direction'] === 'Giden' ? 'sent' : 'received'];
                ++$totals['delivered'];
            }
        }

        return [
            'days' => $days,
            'observed' => $observed,
            'labels' => array_map(static fn (string $date) => substr($date, 8, 2).'.'.substr($date, 5, 2), array_keys($daily)),
            'sent' => array_column($daily, 'sent'),
            'received' => array_column($daily, 'received'),
        ] + $totals;
    }

    private static function dateOf(string $line, \DateTimeImmutable $now): ?string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:T|\s)/', $line, $match)) {
            return $match[1];
        }
        if (!preg_match('/^([A-Z][a-z]{2})\s+(\d{1,2})\s+\d\d:/', $line, $match)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y M j', $now->format('Y').' '.$match[1].' '.$match[2], $now->getTimezone());
        if (!$date) {
            return null;
        }

        return ($date > $now ? $date->modify('-1 year') : $date)->format('Y-m-d');
    }
}
