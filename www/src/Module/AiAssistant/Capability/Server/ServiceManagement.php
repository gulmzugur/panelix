<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Server;

use App\Module\AiAssistant\Platform\Platform;
use App\Module\Panel\Service\EventQueue;
use Symfony\Component\Security\Core\User\UserInterface;

final class ServiceManagement
{
    public function __construct(private readonly Platform $system)
    {
    }

    public function change(string $name, string $type, UserInterface $user): string
    {
        $catalog = $this->system->servicesStatus();
        $name = array_column($catalog, 'serviceName', 'name')[$name] ?? $name;
        $status = fn () => array_column($this->system->servicesStatus(), 'status', 'serviceName')[$name] ?? 'not-installed';
        if ($status() === 'not-installed') {
            throw new \DomainException('Servis kurulu değil veya yönetim listesinde bulunmuyor.');
        }
        $this->system->changeService($name, $type);
        EventQueue::addEvent('SERVICE_'.strtoupper($type), $user, ['service' => $name, 'source' => 'assistant']);
        $state = $status();
        if ($state !== ($type === 'stop' ? 'inactive' : 'active')) {
            throw new \DomainException('Beklenen duruma geçmedi. Güncel durum · '.$state);
        }

        return $name.' · '.$type.' · '.$state;
    }
}
