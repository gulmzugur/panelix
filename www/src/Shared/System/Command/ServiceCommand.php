<?php

declare(strict_types=1);

namespace App\Shared\System\Command;

use App\Shared\System\Command;

abstract class ServiceCommand extends Command
{
    private ?string $service = null;

    abstract protected function action(): string;

    public function setService(string $service): void
    {
        if (!preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_.@:-]*$/D', $service)) {
            throw new \InvalidArgumentException('Invalid service name.');
        }

        $this->service = $service;
    }

    public function service(): string
    {
        return $this->service ?? throw new \LogicException('Missing service name.');
    }

    public function command(): string
    {
        return sprintf('/usr/bin/sudo -n /usr/bin/systemctl %s %s', $this->action(), escapeshellarg($this->service()));
    }
}
