<?php

declare(strict_types=1);

namespace App\Module\WebServer\Command;

use App\Shared\System\Command;

class NginxConfigTestCommand extends Command
{
    public function command(): string
    {
        if (!$this->command) {
            $this->command = '/usr/bin/sudo -n /usr/sbin/nginx -t';
        }

        return $this->command;
    }

    public function successful(): bool
    {
        $output = $this->output() ?? '';

        return !str_contains($output, 'conflicting server name')
            && strpos($output, 'syntax is ok') !== false
            && strpos($output, 'test is successful') !== false;
    }
}