<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;

/**
 * Sistem bilgileri + servis durumları.
 */
class SystemInfo
{
    public function __construct(private readonly CommandExecutor $commandExecutor = new CommandExecutor())
    {
    }

    public function systemInformation(): array
    {
        return [
            'hostname' => gethostname(),
            'kernel' => php_uname('r'),
            'os' => $this->release(),
            'uptime' => $this->uptime(),
            'networkInterface' => $this->networkInterface(),
            'cpuCores' => $this->cores(),
            'cpuModel' => $this->model(),
            'memoryTotal' => $this->memory(),
            'publicIp' => $this->publicIpAddress(),
        ];
    }

    private function services(): array
    {
        $services = [
            'nginx' => 'nginx',
            'mysql' => 'mysql',
            'mariadb' => 'mariadb',
            'postgresql' => 'postgresql',
            'mongod' => 'mongod',
            'redis' => 'redis-server',
            'docker' => 'docker',
            'postfix' => 'postfix',
            'dovecot' => 'dovecot',
            'supervisor' => 'supervisor',
            'fail2ban' => 'fail2ban',
        ];

        $php = [];
        foreach (array_reverse(glob('/etc/php/*/fpm', GLOB_ONLYDIR) ?: []) as $directory) {
            $version = basename(dirname($directory));
            if (preg_match('/^[0-9]+\.[0-9]+$/D', $version)) {
                $php['php-fpm-'.$version] = 'php'.$version.'-fpm';
            }
        }
        return ['nginx' => 'nginx'] + ($php ?: ['php-fpm' => 'php8.6-fpm']) + $services;
    }

    public function servicesStatus(): array
    {
        $result = [];
        foreach ($this->services() as $name => $serviceName) {
            $command = new Command();
            $command->setName('ServiceStatus:'.$serviceName);
            $command->setCommand(sprintf(
                '/usr/bin/systemctl show --property=LoadState,ActiveState -- %s',
                escapeshellarg($serviceName.'.service'),
            ));

            try {
                $this->commandExecutor->execute($command, 10);
                $states = preg_split('/\r?\n/', (string) $command->output());
                $status = match (true) {
                    in_array('ActiveState=active', $states, true) => 'active',
                    in_array('LoadState=loaded', $states, true), in_array('LoadState=masked', $states, true) => 'inactive',
                    default => 'not-installed',
                };
            } catch (\RuntimeException) {
                $status = 'not-installed';
            }

            $result[] = compact('name', 'serviceName', 'status');
        }

        return $result;
    }

    /**
     * Paket güncellemeleri (server-overview "Güncellemeler/Güvenlik yamaları").
     * apt tabanlı dağıtımlar: upgradable paket sayısı + security deposundan
     * gelenler. apt yoksa (Windows geliştirme / non-deb) null döner.
     *
     * @return array{total:int, security:int}|null
     */
    public function updates(): ?array
    {
        $list = new Command();
        $list->setName('UpgradablePackages');
        $list->setCommand('/usr/bin/apt list --upgradable 2>/dev/null');

        try {
            $this->commandExecutor->execute($list, 30);
        } catch (\Exception $e) {
            return null;
        }

        $lines = array_filter(array_map('trim', preg_split('/\r?\n/', $list->output() ?? '')), fn (string $l) => $l !== '' && !str_starts_with($l, 'Listing...'));
        $total = count($lines);

        $security = 0;

        foreach ($lines as $line) {
            if (str_contains($line, '-security')) {
                ++$security;
            }
        }

        return ['total' => $total, 'security' => $security];
    }

    public function switchService(string $serviceName, bool $start): void
    {
        $this->control($serviceName, $start ? 'start' : 'stop');
    }

    public function restartService(string $serviceName): void
    {
        $this->control($serviceName, 'restart');
    }

    public function reloadService(string $serviceName): void
    {
        $this->control($serviceName, 'reload');
    }

    private function control(string $service, string $action): void
    {
        if (!in_array($service, $this->services(), true)) {
            throw new \InvalidArgumentException('Bilinmeyen servis.');
        }

        $command = new Command();
        $command->setName('Service'.ucfirst($action));
        $command->setCommand(sprintf('/usr/bin/sudo /usr/bin/systemctl %s %s', $action, escapeshellarg($service)));
        $this->commandExecutor->execute($command, 60);
    }

    private function networkInterface(): ?string
    {
        if (!is_readable('/proc/net/route')) {
            return null;
        }
        foreach (file('/proc/net/route', FILE_IGNORE_NEW_LINES) ?: [] as $route) {
            $fields = preg_split('/\s+/', trim($route));
            if (($fields[1] ?? '') !== '00000000' || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/D', $fields[0])) {
                continue;
            }
            $interface = $fields[0];
            $speed = (int) @file_get_contents('/sys/class/net/'.$interface.'/speed');
            if ($speed <= 0) {
                return $interface;
            }

            return $interface.' · '.($speed >= 1000 ? ($speed / 1000).' Gbps' : $speed.' Mbps');
        }

        return null;
    }

    private function release(): string
    {
        $content = @file_get_contents('/etc/os-release');

        if ($content === false) {
            return php_uname('s');
        }

        preg_match('/^PRETTY_NAME="(.+)"/m', $content, $m);

        return $m[1] ?? php_uname('s');
    }

    private function uptime(): int
    {
        $content = @file_get_contents('/proc/uptime');

        if ($content === false) {
            return 0;
        }

        return (int)explode(' ', trim($content))[0];
    }

    private function cores(): int
    {
        return (int)(shell_exec('nproc') ?? 1);
    }

    private function model(): string
    {
        $content = @file_get_contents('/proc/cpuinfo');

        if ($content === false) {
            return 'Unknown';
        }

        preg_match('/^model name\s*:\s*(.+)$/m', $content, $m);

        return trim($m[1] ?? 'Unknown');
    }

    private function memory(): int
    {
        $content = @file_get_contents('/proc/meminfo');
        preg_match('/^MemTotal:\s+(\d+)\s+kB/m', $content ?: '', $m);

        return ((int)($m[1] ?? 0)) * 1024;
    }

    /**
     * Genel IPv4 adresi (curl ifconfig.me) — mail setup doğrulaması da kullanır.
     */
    public function publicIpAddress(): ?string
    {
        $command = new Command();
        $command->setName('PublicIp');
        $command->setCommand('/usr/bin/curl -s --max-time 5 https://ifconfig.me');

        try {
            $this->commandExecutor->execute($command, 10);

            $ip = trim($command->output() ?? '');

            return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
        } catch (\Exception $e) {
            return null;
        }
    }
}