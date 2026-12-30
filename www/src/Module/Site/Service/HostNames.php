<?php

declare(strict_types=1);

namespace App\Module\Site\Service;

use App\Module\Site\Entity\Domain;
use App\Module\Site\Entity\Subdomain;
use Doctrine\ORM\EntityManagerInterface;

final class HostNames
{
    /** @return list<string> */
    public static function site(string $name): array
    {
        return str_starts_with($name, 'www.') ? [$name] : [$name, 'www.'.$name];
    }

    public static function assertAvailable(EntityManagerInterface $entities, string $name, bool $site): void
    {
        $hosts = $site ? self::site($name) : [$name];
        $panel = (new \App\Module\Panel\Service\PanelAddress())->active();
        if ($panel && in_array($panel['host'], $hosts, true)) {
            throw new \InvalidArgumentException('Bu adres yönetim paneline ayrılmıştır.');
        }
        $domains = $hosts;
        if (str_starts_with($name, 'www.') && !str_starts_with($name, 'www.www.')) {
            $domains[] = substr($name, 4);
        }

        if ($entities->getRepository(Domain::class)->count(['domainName' => $domains])
            || $entities->getRepository(Subdomain::class)->count(['host' => $hosts])) {
            throw new \InvalidArgumentException('Bu alan adı zaten kullanılıyor.');
        }
    }
}
