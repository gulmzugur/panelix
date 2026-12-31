<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Platform;

use App\Module\Monitoring\Service\LogReader;
use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Nginx\Vhosts;

final class LocalPlatform implements Platform
{
    public function __construct(
        private readonly SystemInfo $system,
        private readonly LogReader $logs,
        private readonly Vhosts $vhosts,
    ) {
    }

    public function servicesStatus(): array
    {
        return $this->system->servicesStatus();
    }

    public function changeService(string $service, string $operation): void
    {
        match ($operation) {
            'start', 'stop' => $this->system->switchService($service, $operation === 'start'),
            'restart' => $this->system->restartService($service),
            'reload' => $this->system->reloadService($service),
        };
    }

    public function readDomainLog(Domain $domain, string $type, int $lines): string
    {
        return $this->logs->readDomainLog($domain, $type, $lines);
    }

    public function publish(Domain $domain, callable $commit): void
    {
        $this->vhosts->update($domain, null, $commit);
    }
}
