<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use Symfony\Component\Process\Process;

class PanelAddress
{
    public function active(): ?array
    {
        $path = '/etc/nginx/panelix-address/active.conf';
        if (is_readable($path) && preg_match('/^# panelix ([a-z0-9.-]+) (\d+)\n/', (string) file_get_contents($path), $match)) {
            return ['host' => $match[1], 'port' => (int) $match[2]];
        }

        return null;
    }

    public function apply(string $host, int $port): void
    {
        if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_contains($host, '.') || str_ends_with($host, '.') || filter_var($host, FILTER_VALIDATE_IP)
            || $port < 1024 || $port > 65535 || $port === 8085) {
            throw new \InvalidArgumentException('Geçerli bir tam alan adı ve panel portu girin.');
        }

        (new Process(['/usr/bin/sudo', '-n', '/usr/local/sbin/panelix-address', $host, (string) $port], null, null, null, 12))->mustRun();
    }
}
