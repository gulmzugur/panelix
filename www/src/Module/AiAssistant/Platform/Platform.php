<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Platform;

use App\Module\Site\Entity\Domain;

interface Platform
{
    public function servicesStatus(): array;

    public function changeService(string $service, string $operation): void;

    public function readDomainLog(Domain $domain, string $type, int $lines): string;

    public function publish(Domain $domain, callable $commit): void;
}
