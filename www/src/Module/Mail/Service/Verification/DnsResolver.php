<?php

declare(strict_types=1);

namespace App\Module\Mail\Service\Verification;

/**
 * PHP'nin yerleşik DNS fonksiyonları etrafında sıkı girdi doğrulamalı küçük
 * yardımcı. Tüm lookup'lar salt-okunurdur, shell kullanılmaz.
 */
class DnsResolver
{
    /**
     * Verilen DNS adındaki TXT string listesini döndürür.
     */
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT);

        if (false === $records) {
            return [];
        }

        $values = [];

        foreach ($records as $record) {
            if (isset($record['txt'])) {
                $values[] = (string)$record['txt'];
            } elseif (isset($record['entries']) && is_array($record['entries'])) {
                foreach ($record['entries'] as $entry) {
                    $values[] = (string)$entry;
                }
            }
        }

        return $values;
    }

    public function aRecords(string $name): array
    {
        $records = @dns_get_record($name, DNS_A);

        if (false === $records) {
            return [];
        }

        $ips = [];

        foreach ($records as $r) {
            if (isset($r['ip'])) {
                $ips[] = (string)$r['ip'];
            }
        }

        return $ips;
    }

    public function aaaaRecords(string $name): array
    {
        $records = @dns_get_record($name, DNS_AAAA);

        if (false === $records) {
            return [];
        }

        $ips = [];

        foreach ($records as $r) {
            if (isset($r['ipv6'])) {
                $ips[] = (string)$r['ipv6'];
            }
        }

        return $ips;
    }

    public function mxRecords(string $name): array
    {
        $records = @dns_get_record($name, DNS_MX);

        if (false === $records) {
            return [];
        }

        $result = [];

        foreach ($records as $r) {
            if (isset($r['target']) && isset($r['pri'])) {
                $result[] = ['target' => (string)$r['target'], 'pri' => (int)$r['pri']];
            }
        }

        usort($result, function (array $a, array $b): int {
            return $a['pri'] <=> $b['pri'];
        });

        return $result;
    }

    public function ptrRecords(string $reverseName): array
    {
        $records = @dns_get_record($reverseName, DNS_PTR);

        if (false === $records) {
            return [];
        }

        $hosts = [];

        foreach ($records as $r) {
            if (isset($r['target'])) {
                $hosts[] = (string)$r['target'];
            }
        }

        return $hosts;
    }

    public function resolveHostname(string $name): ?string
    {
        $ip = @gethostbyname($name);

        if (false === $ip || $ip === $name) {
            return null;
        }

        return $ip;
    }
}
