<?php

declare(strict_types=1);

namespace App\Module\Cloudflare\Service;

use App\Module\Cloudflare\Entity\CloudflareZone;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;

final class Zones
{
    private const SETTINGS = [
        'sslMode' => 'ssl',
        'alwaysUseHttps' => 'always_use_https',
        'automaticHttpsRewrites' => 'automatic_https_rewrites',
        'developmentMode' => 'development_mode',
        'securityLevel' => 'security_level',
        'browserCheck' => 'browser_check',
        'botFightMode' => 'bot_fight_mode',
        'cacheLevel' => 'cache_level',
    ];

    public function __construct(
        private readonly Cloudflare $api,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function link(Domain $domain): CloudflareZone
    {
        $remote = $this->api->zone($domain->getDomainName());
        if ($remote === null) {
            throw new \RuntimeException('Cloudflare zone not found.');
        }

        $settings = $this->api->zoneSettings($remote['id'], ['ssl', 'always_use_https', 'automatic_https_rewrites', 'development_mode']);
        $zone = $domain->cloudflareZone() ?? new CloudflareZone();
        $zone->setZoneId($remote['id']);
        $zone->setZoneName($remote['name']);
        foreach ($settings as $name => $value) {
            if (is_string($value)) {
                $this->apply($zone, $name, $value);
            }
        }
        $zone->setDomain($domain);
        $domain->setCloudflareZone($zone);
        $this->entityManager->persist($zone);
        $this->entityManager->flush();

        return $zone;
    }

    public function unlink(CloudflareZone $zone): void
    {
        $zone->domain()?->setCloudflareZone(null);
        $this->entityManager->remove($zone);
        $this->entityManager->flush();
    }

    public function update(CloudflareZone $zone, array $input): void
    {
        $changes = [];
        foreach (self::SETTINGS as $field => $name) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = $input[$field];
            $allowed = match ($field) {
                'sslMode' => ['off', 'flexible', 'full', 'strict'],
                'securityLevel' => ['essentially_off', 'low', 'medium', 'high', 'under_attack'],
                'cacheLevel' => ['basic', 'simplified', 'aggressive'],
                default => ['0', '1'],
            };
            if (!in_array($value, $allowed, true)) {
                throw new \InvalidArgumentException('Invalid zone setting.');
            }
            $changes[$name] = match ($value) {
                '0' => 'off',
                '1' => 'on',
                default => $value,
            };
        }
        if (!$changes) {
            throw new \InvalidArgumentException('No zone settings supplied.');
        }

        foreach ($changes as $name => $value) {
            $this->api->zoneSetting($zone->zoneId(), $name, $value);
            if (!$this->apply($zone, $name, $value)) {
                continue;
            }
            // Each remote write is independent. Persist only confirmed changes.
            $this->entityManager->flush();
        }
    }

    private function apply(CloudflareZone $zone, string $name, string $value): bool
    {
        switch ($name) {
            case 'ssl':
                $zone->setSslMode($value);
                break;
            case 'always_use_https':
                $zone->setAlwaysUseHttps($value === 'on');
                break;
            case 'automatic_https_rewrites':
                $zone->setAutomaticHttpsRewrites($value === 'on');
                break;
            case 'development_mode':
                $zone->setDevelopmentMode($value === 'on');
                break;
            default:
                return false;
        }

        return true;
    }
}
