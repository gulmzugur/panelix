<?php

declare(strict_types=1);

namespace App\Module\Cloudflare\Service;

use App\Module\Panel\Entity\Config;
use App\Shared\Service\Crypto;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Cloudflare API v4 client — Free plan kapsamındaki özellikler.
 * Global API token config tablosunda Crypto ile şifreli saklanır.
 */
class Cloudflare
{
    public const API_BASE_URL = 'https://api.cloudflare.com/client/v4';

    private const TOKEN = 'cloudflare_api_token';

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function connect(#[\SensitiveParameter] string $apiToken): array
    {
        $apiToken = trim($apiToken);
        if ($apiToken === '' || preg_match('/[\x00-\x20\x7f]/', $apiToken)) {
            throw new \InvalidArgumentException('Geçersiz Cloudflare API anahtarı.');
        }
        $response = $this->http->request('GET', self::API_BASE_URL.'/user/tokens/verify', [
            'auth_bearer' => $apiToken, 'max_redirects' => 0, 'timeout' => 10,
        ]);
        $data = $response->toArray();

        if (($data['success'] ?? false) !== true || ($data['result']['status'] ?? null) !== 'active') {
            throw new \RuntimeException('Invalid Cloudflare API token');
        }

        $config = $this->config();
        if ($config === null) {
            $config = new Config();
            $config->setConfigKey(self::TOKEN);
        }

        $config->setConfigValue(Crypto::encrypt($apiToken));
        $this->entityManager->persist($config);
        $this->entityManager->flush();

        return $data;
    }

    public function disconnect(): void
    {
        $config = $this->config();

        if ($config !== null) {
            $this->entityManager->remove($config);
            $this->entityManager->flush();
        }
    }

    public function connected(): bool
    {
        return $this->token() !== null;
    }

    public function token(): ?string
    {
        $config = $this->config();

        if ($config === null || !$config->configValue()) {
            return null;
        }

        try {
            return Crypto::decrypt($config->configValue());
        } catch (\Exception $e) {
            return null;
        }
    }

    public function zone(string $name): ?array
    {
        $zones = $this->request('GET', '/zones?name='.rawurlencode($name))['result'] ?? [];

        foreach ($zones as $zone) {
            if (strcasecmp($zone['name'] ?? '', $name) === 0 && preg_match('/^[a-f0-9]{32}$/D', $zone['id'] ?? '')) {
                return $zone;
            }
        }

        return null;
    }

    public function listDnsRecords(string $zoneId): array
    {
        $records = [];
        $page = 1;
        do {
            $data = $this->request('GET', sprintf('/zones/%s/dns_records?per_page=100&page=%d', $zoneId, $page));
            $items = $data['result'] ?? null;
            if (!is_array($items) || !array_is_list($items) || (int) ($data['result_info']['page'] ?? $page) !== $page) {
                throw new \RuntimeException('Invalid DNS response.');
            }
            $pages = (int) ($data['result_info']['total_pages'] ?? 1);
            if (!$items && $page < $pages) {
                throw new \RuntimeException('Incomplete DNS response.');
            }
            array_push($records, ...$items);
        } while (++$page <= $pages);

        return $records;
    }

    public function saveDnsRecord(string $zoneId, ?string $record, string $type, string $name, string $content, int $ttl, bool $proxied, int $priority): void
    {
        if (!in_array($type, ['A', 'AAAA', 'CNAME', 'TXT', 'MX', 'NS', 'SRV', 'CAA'], true)
            || trim($content) === '' || $ttl < 1 || $ttl > 86400
            || ($type === 'MX' && ($priority < 0 || $priority > 65535))
            || ($proxied && !in_array($type, ['A', 'AAAA', 'CNAME'], true))) {
            throw new \InvalidArgumentException('Invalid DNS record.');
        }
        if (($type === 'A' && !filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
            || ($type === 'AAAA' && !filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))) {
            throw new \InvalidArgumentException('Invalid DNS address.');
        }

        $path = '/zones/'.$zoneId.'/dns_records';
        $payload = ['type' => $type, 'name' => $name, 'content' => $content, 'ttl' => $proxied ? 1 : $ttl, 'proxied' => $proxied];
        if ($type === 'MX') {
            $payload['priority'] = $priority;
        }
        if ($record === null) {
            $this->request('POST', $path, $payload);
        } else {
            $this->request('PATCH', $path.'/'.$record, $payload);
        }
    }

    public function deleteDnsRecord(string $zoneId, string $recordId): void
    {
        $this->request('DELETE', sprintf('/zones/%s/dns_records/%s', $zoneId, $recordId));
    }

    public function toggleDnsRecordProxy(string $zoneId, string $recordId, bool $proxied): void
    {
        $this->request('PATCH', sprintf('/zones/%s/dns_records/%s', $zoneId, $recordId), ['proxied' => $proxied]);
    }

    public function purgeCache(string $zoneId, bool $purgeEverything = true, array $files = []): void
    {
        if ($purgeEverything === (bool) $files || count($files) > 30) {
            throw new \InvalidArgumentException('Geçersiz önbellek kapsamı.');
        }
        $payload = $purgeEverything ? ['purge_everything' => true] : ['files' => array_values($files)];
        $this->request('POST', '/zones/'.$zoneId.'/purge_cache', $payload);
    }

    public static function purgeUrls(string $zone, string $input): array
    {
        $zone = strtolower(rtrim($zone, '.'));
        $urls = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $input)), 'strlen')));
        if (!$zone || !$urls || count($urls) > 30) {
            throw new \InvalidArgumentException('1 ile 30 arasında URL girin.');
        }
        foreach ($urls as $url) {
            $parts = parse_url($url);
            $host = strtolower($parts['host'] ?? '');
            if (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL)
                || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
                || isset($parts['user']) || isset($parts['fragment']) || str_contains($url, '\\')
                || ($host !== $zone && !str_ends_with($host, '.'.$zone))) {
                throw new \InvalidArgumentException('Yalnızca bu bölgeye ait tam HTTP veya HTTPS adreslerini girin.');
            }
        }

        return $urls;
    }

    public function dnssecStatus(string $zoneId): ?array
    {
        try {
            return $this->request('GET', '/zones/'.$zoneId.'/dnssec')['result'] ?? null;
        } catch (\RuntimeException) {
            return null;
        }
    }

    public function analytics(string $zoneId, \DateTimeInterface $since, \DateTimeInterface $until): array
    {
        $query = <<<'GRAPHQL'
            query Traffic($zone: string, $start: Time, $end: Time) {
              viewer {
                zones(filter: {zoneTag: $zone}) {
                  totals: httpRequests1hGroups(limit: 1, filter: {datetime_geq: $start, datetime_lt: $end}) {
                    sum { requests cachedRequests bytes threats }
                    uniq { uniques }
                  }
                  series: httpRequests1hGroups(limit: 721, orderBy: [datetime_ASC], filter: {datetime_geq: $start, datetime_lt: $end}) {
                    dimensions { datetime }
                    sum { requests cachedRequests }
                  }
                }
              }
            }
            GRAPHQL;
        $utc = new \DateTimeZone('UTC');
        $variables = [
            'zone' => $zoneId,
            'start' => \DateTimeImmutable::createFromInterface($since)->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            'end' => \DateTimeImmutable::createFromInterface($until)->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
        ];

        try {
            $data = $this->request('POST', '/graphql', compact('query', 'variables'));
        } catch (\RuntimeException) {
            return [];
        }

        $zone = $data['data']['viewer']['zones'][0] ?? [];
        $totals = $zone['totals'][0] ?? [];
        $sum = $totals['sum'] ?? [];
        if (!isset($sum['requests'], $sum['cachedRequests'], $sum['bytes'], $sum['threats'], $totals['uniq']['uniques'])) {
            return [];
        }

        $points = [];
        foreach ($zone['series'] ?? [] as $point) {
            if (!isset($point['dimensions']['datetime'], $point['sum']['requests'], $point['sum']['cachedRequests'])) {
                return [];
            }
            $points[] = [
                'since' => $point['dimensions']['datetime'],
                'requests' => (int) $point['sum']['requests'],
                'cached' => (int) $point['sum']['cachedRequests'],
            ];
        }

        return [
            'totals' => [
                'requests' => (int) $sum['requests'],
                'cached' => (int) $sum['cachedRequests'],
                'bandwidth' => (int) $sum['bytes'],
                'threats' => (int) $sum['threats'],
                'uniques' => (int) $totals['uniq']['uniques'],
            ],
            'timeseries' => $points,
        ];
    }

    public function zoneSettings(string $zoneId, array $names = [
        'development_mode', 'security_level', 'browser_check', 'bot_fight_mode',
        'cache_level', 'browser_cache_ttl', 'challenge_passage',
    ]): array
    {
        $token = $this->token();
        if ($token === null) {
            return [];
        }

        $pending = [];
        foreach ($names as $name) {
            $url = self::API_BASE_URL.'/zones/'.$zoneId.'/settings/'.rawurlencode($name);
            $pending[$name] = $this->http->request('GET', $url, [
                'auth_bearer' => $token, 'max_redirects' => 0, 'timeout' => 10,
            ]);
        }

        $settings = [];
        foreach ($pending as $name => $response) {
            try {
                $data = $response->toArray();
                if (($data['success'] ?? false) === true && isset($data['result']['value'])) {
                    $settings[$name] = $data['result']['value'];
                }
            } catch (\RuntimeException) {
                // A missing permission for one setting must not hide the others.
            }
        }

        return $settings;
    }

    public function zoneSetting(string $zoneId, string $name, string $value): void
    {
        $this->request('PATCH', '/zones/'.$zoneId.'/settings/'.rawurlencode($name), ['value' => $value]);
    }

    private function config(): ?Config
    {
        return $this->entityManager->getRepository(Config::class)->findOneBy(['configKey' => self::TOKEN]);
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $token = $this->token() ?? throw new \RuntimeException('Cloudflare is not connected.');
        $options = ['auth_bearer' => $token, 'max_redirects' => 0, 'timeout' => 10];
        if ($body !== null) {
            $options['json'] = $body;
        }

        $data = $this->http->request($method, self::API_BASE_URL.$path, $options)->toArray();
        $success = $path === '/graphql' ? isset($data['data']) && empty($data['errors']) : ($data['success'] ?? false) === true;
        if (!$success) {
            throw new \RuntimeException('Cloudflare işlemi onaylamadı.');
        }

        return $data;
    }
}
