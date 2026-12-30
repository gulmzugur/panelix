<?php

declare(strict_types=1);

namespace App\Module\Ssl\Service;

use App\Module\Cloudflare\Service\Cloudflare;
use App\Module\Cloudflare\Service\Zones;
use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Site\Entity\Domain;

final class SiteDns
{
    public function __construct(private Cloudflare $api, private Zones $zones, private SystemInfo $system)
    {
    }

    public function link(Domain $site): void
    {
        if ($this->api->connected() && !$site->cloudflareZone()) {
            $this->zones->link($site);
        }
    }

    public static function names(Domain $site): array
    {
        $name = strtolower($site->getDomainName());
        $names = [$name];
        if (!str_starts_with($name, 'www.')) {
            $names[] = 'www.'.$name;
        }
        foreach ($site->subdomains() as $sub) {
            if ($sub->active() && str_ends_with($sub->host(), '.'.$name)) {
                $names[] = $sub->host();
            }
        }
        return array_values(array_unique($names));
    }

    public function records(Domain $site, bool $provision = false): array
    {
        $ip = $this->system->publicIpAddress();
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $ip = null;
        }
        $zone = $site->cloudflareZone();
        $managed = $zone && $zone->zoneName() === $site->getDomainName() && $this->api->connected();
        $remote = [];
        if ($managed) {
            try {
                foreach ($this->api->listDnsRecords($zone->zoneId()) as $item) {
                    $remote[strtolower(rtrim($item['name'], '.'))][] = $item;
                }
            } catch (\Throwable) {
                $managed = false;
            }
        }
        $rows = [];
        foreach (self::names($site) as $name) {
            $found = array_filter($remote[$name] ?? [], static fn ($r) => in_array($r['type'], ['A','AAAA','CNAME'], true));
            $error = false;
            if ($managed && $provision && !$found && $ip) {
                try {
                    $this->api->saveDnsRecord($zone->zoneId(), null, 'A', $name, $ip, 1, false, 0);
                } catch (\Throwable) {
                    $error = true;
                }
            }
            $addresses = array_values(array_unique(array_column(@dns_get_record($name, DNS_A) ?: [], 'ip')));
            $proxy = false;
            foreach ($found as $record) {
                if (($record['proxied'] ?? false) && $record['type'] === 'A' && $record['content'] === $ip) {
                    $proxy = true;
                }
            }
            $ready = $ip && ($addresses === [$ip] || ($proxy && $addresses));
            $rows[$name] = [
                'ip' => $ip, 'addresses' => $addresses, 'ready' => $ready,
                'managed' => $managed, 'error' => $error, 'proxied' => $proxy,
                'covered' => in_array($name, $site->activeCertificate()?->domains() ?? [], true),
            ];
        }
        return $rows;
    }
}
