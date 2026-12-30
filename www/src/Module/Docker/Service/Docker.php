<?php

declare(strict_types=1);

namespace App\Module\Docker\Service;

use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Symfony\Component\Console\Input\StringInput;

/**
 * docker CLI wrapper — tüm docker işlemleri CommandExecutor üzerinden.
 */
class Docker
{
    public function __construct(private readonly CommandExecutor $executor)
    {
    }

    public function available(): bool
    {
        return $this->version() !== null;
    }

    public function version(): ?string
    {
        try {
            $command = $this->buildCommand(['version', '--format', "'{{.Server.Version}}'"]);
            $this->executor->execute($command, 10);

            return trim((string) $command->output()) ?: null;
        } catch (\RuntimeException) {
            return null;
        }
    }

    /** A failed inventory must not be treated as an empty server. */
    public function listContainers(): ?array
    {
        $format = "'{{.ID}}|{{.Names}}|{{.Image}}|{{.Status}}|{{.Ports}}|{{.State}}|{{.Networks}}|{{.Mounts}}'";
        $command = $this->buildCommand(['ps', '-a', '--no-trunc', '--format', $format]);

        try {
            $this->executor->execute($command, 20);
        } catch (\RuntimeException) {
            return null;
        }

        $containers = [];
        foreach (preg_split('/\r?\n/', trim($command->output() ?? '')) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $parts = explode('|', $line);
            if (count($parts) !== 8 || !preg_match('/^[a-f0-9]{64}$/D', $parts[0]) || $parts[5] === '') {
                return null;
            }
            $containers[] = [
                'id' => $parts[0],
                'name' => $parts[1],
                'image' => $parts[2],
                'status' => $parts[3],
                'ports' => $parts[4],
                'state' => $parts[5],
                'networks' => array_filter(explode(',', $parts[6])),
                'volumes' => array_filter(explode(',', $parts[7])),
            ];
        }

        return $containers;
    }

    public function inspectContainer(string $containerId): ?array
    {
        $command = $this->buildCommand(['inspect', escapeshellarg($containerId)]);

        try {
            $this->executor->execute($command, 15);

            $data = json_decode($command->output() ?? 'null', true);

            return $data[0] ?? null;
        } catch (\RuntimeException) {
            return null;
        }
    }

    public function containerStats(string $containerId): ?array
    {
        $command = $this->buildCommand([
            'stats', '--no-stream', '--format',
            "'{{.CPUPerc}}|{{.MemUsage}}|{{.MemPerc}}|{{.NetIO}}'",
            escapeshellarg($containerId),
        ]);

        try {
            $this->executor->execute($command, 30);

            $parts = explode('|', trim($command->output() ?? ''));

            return [
                'cpu' => $parts[0] ?? null,
                'memUsage' => $parts[1] ?? null,
                'memPerc' => $parts[2] ?? null,
                'netIO' => $parts[3] ?? null,
            ];
        } catch (\RuntimeException) {
            return null;
        }
    }

    public function containerLogs(string $containerId, int $tailLines = 200): string
    {
        $command = $this->buildCommand(['logs', '--tail', (string) $tailLines, escapeshellarg($containerId)]);

        try {
            $this->executor->execute($command, 30);

            return $command->output() ?? '';
        } catch (\RuntimeException) {
            return '';
        }
    }

    public function createContainer(array $options): string
    {
        $args = ['run', '-d', '--name', escapeshellarg($options['name'])];

        foreach ($options['ports'] ?? [] as $hostPort => $containerPort) {
            $args[] = '-p';
            $args[] = escapeshellarg($hostPort.':'.$containerPort);
        }

        foreach ($options['volumes'] ?? [] as $host => $container) {
            $args[] = '-v';
            $args[] = escapeshellarg($host.':'.$container);
        }

        foreach ($options['env'] ?? [] as $key => $value) {
            $args[] = '-e';
            $args[] = escapeshellarg($key.'='.$value);
        }

        if (!empty($options['restart'])) {
            $args[] = '--restart';
            $args[] = escapeshellarg($options['restart']);
        }

        $args[] = '--';
        $args[] = escapeshellarg($options['image']);

        $arguments = new StringInput($options['command'] ?? '');
        foreach ($arguments->getRawTokens() as $argument) {
            $args[] = escapeshellarg($argument);
        }

        $command = $this->buildCommand($args);
        $this->executor->execute($command, 120);

        return trim($command->output() ?? '');
    }

    public function containerAction(string $containerId, string $action): void
    {
        if (!in_array($action, ['start', 'stop', 'restart', 'pause', 'unpause', 'kill'], true)) {
            throw new \InvalidArgumentException('Invalid container action');
        }

        $command = $this->buildCommand([$action, escapeshellarg($containerId)]);
        $this->executor->execute($command, 60);
    }

    public function deleteContainer(string $containerId, bool $force = true): void
    {
        $args = ['rm'];

        if ($force) {
            $args[] = '-f';
        }

        $args[] = escapeshellarg($containerId);

        $command = $this->buildCommand($args);
        $this->executor->execute($command, 30);
    }

    public function listImages(): array
    {
        $command = $this->buildCommand([
            'images', '--format',
            "'{{.ID}}|{{.Repository}}|{{.Tag}}|{{.Size}}|{{.CreatedAt}}'",
        ]);

        try {
            $this->executor->execute($command, 20);
        } catch (\RuntimeException) {
            return [];
        }

        $images = [];
        foreach (preg_split('/\r?\n/', trim($command->output() ?? '')) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $parts = explode('|', $line);
            $images[] = [
                'id' => $parts[0] ?? '',
                'repository' => $parts[1] ?? '',
                'tag' => $parts[2] ?? '',
                'size' => $parts[3] ?? '',
                'createdAt' => $parts[4] ?? '',
            ];
        }

        return $images;
    }

    public function pullImage(string $image): void
    {
        $command = $this->buildCommand(['pull', '--', escapeshellarg($image)]);
        $this->executor->execute($command, 600);
    }

    public function deleteImage(string $image): void
    {
        if (!preg_match('/^[a-f0-9]{12}$/D', $image)) {
            throw new \InvalidArgumentException('Geçersiz Docker imaj kimliği.');
        }

        $command = $this->buildCommand(['image', 'rm', '--', escapeshellarg($image)]);
        $this->executor->execute($command, 60);
    }

    public function listVolumes(): array
    {
        $command = $this->buildCommand(['volume', 'ls', '--format', "'{{.Name}}|{{.Driver}}'"]);

        try {
            $this->executor->execute($command, 15);
        } catch (\RuntimeException) {
            return [];
        }

        $volumes = [];
        foreach (preg_split('/\r?\n/', trim($command->output() ?? '')) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $parts = explode('|', $line);
            $volumes[] = ['name' => $parts[0] ?? '', 'driver' => $parts[1] ?? ''];
        }

        return $volumes;
    }

    public function listNetworks(): array
    {
        $command = $this->buildCommand(['network', 'ls', '--format', "'{{.ID}}|{{.Name}}|{{.Driver}}|{{.Scope}}'"]);

        try {
            $this->executor->execute($command, 15);
        } catch (\RuntimeException) {
            return [];
        }

        $networks = [];
        foreach (preg_split('/\r?\n/', trim($command->output() ?? '')) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $parts = explode('|', $line);
            $networks[] = [
                'id' => $parts[0] ?? '',
                'name' => $parts[1] ?? '',
                'driver' => $parts[2] ?? '',
                'scope' => $parts[3] ?? '',
            ];
        }

        return $networks;
    }

    public function compose(string $composeFile, string $action, ?string $projectName = null): string
    {
        if (!in_array($action, ['up -d', 'down', 'restart', 'pull', 'config'], true)) {
            throw new \InvalidArgumentException('Invalid compose action');
        }

        $args = ['compose'];

        if ($projectName) {
            $args[] = '-p';
            $args[] = escapeshellarg($projectName);
        }

        $args[] = '-f';
        $args[] = escapeshellarg($composeFile);
        $args[] = $action;

        $command = $this->buildCommand($args);
        $this->executor->execute($command, 600);

        return $command->output() ?? '';
    }

    /**
     * YAML doğrulaması: docker compose config çıktısı başarılıysa geçerli.
     */
    public function validateCompose(string $composeFile): bool
    {
        try {
            $this->compose($composeFile, 'config');

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function buildCommand(array $args): Command
    {
        $command = new Command();
        $command->setName('Docker');
        // Ubuntu grants the service account sudo for Docker, not direct socket access.
        $prefix = is_executable('/usr/bin/sudo') && !is_writable('/var/run/docker.sock')
            && function_exists('posix_geteuid') && (posix_getpwuid(posix_geteuid())['name'] ?? '') === 'panelix'
            ? '/usr/bin/sudo -n ' : '';
        $command->setCommand($prefix.'/usr/bin/docker '.implode(' ', $args));

        return $command;
    }
}