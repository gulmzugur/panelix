<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Database;

use App\Module\Database\Entity\Database;
use App\Module\Database\Service\Databases;
use App\Module\Site\Entity\Domain;

final class SiteDatabases
{
    public function __construct(private readonly Databases $databases)
    {
    }

    public function create(Domain $site, string $name, string $type): void
    {
        $this->databases->create($site, $name, $type, null);
    }

    public function optimize(Domain $site, string $name): string
    {
        $database = $site->databases()->filter(static fn (Database $db) => $db->name() === $name)->first();
        if (!$database) {
            throw new \DomainException('Bu sitede veritabanı bulunamadı.');
        }

        return $name.' · '.$this->databases->optimize($database);
    }
}
