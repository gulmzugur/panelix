<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Symfony\Component\Process\Process;

final class PackageCatalog
{
    public function __construct(private readonly CommandExecutor $executor)
    {
    }

    public function packages(): array
    {
        $probe = new Command();
        $probe->setName('PackageCatalog');
        $probe->setCommand('/bin/bash /opt/panelix/scripts/os/profile.sh inventory');
        try {
            $this->executor->execute($probe, 25);
        } catch (\RuntimeException) {
            return [];
        }

        $rows = [];
        foreach (explode("\n", (string) $probe->output()) as $line) {
            $fields = explode('|', $line);
            if (count($fields) !== 5) {
                continue;
            }
            [$package, $name, $category, $installed, $candidate] = $fields;
            $installed = in_array($installed, ['', '(none)'], true) ? null : $installed;
            $candidate = in_array($candidate, ['', '(none)'], true) ? null : $candidate;
            // Do not offer a competing APT daemon or replace a managed toolchain.
            $managed = match ($package) {
                'mysql-server' => is_readable('/etc/systemd/system/mysql.service') && str_contains((string) file_get_contents('/etc/systemd/system/mysql.service'), 'Panelix managed mysql'),
                'mariadb-server' => is_readable('/etc/systemd/system/mariadb.service') && str_contains((string) file_get_contents('/etc/systemd/system/mariadb.service'), 'Panelix managed'),
                'mongodb-org' => is_readable('/etc/systemd/system/mongod.service') && str_contains((string) file_get_contents('/etc/systemd/system/mongod.service'), 'Panelix managed'),
                'nodejs' => (bool) array_filter(glob('/opt/panelix/runtimes/node-[0-9]*/bin/node') ?: [], 'is_executable'),
                'golang-go', 'golang' => (bool) glob('/opt/panelix/runtimes/go1.*/bin/go'),
                default => false,
            };
            if ($managed) {
                $installed = 'Panelix';
                $candidate = null;
            }
            $available = $candidate !== null && $candidate !== $installed;
            $rows[$package] = compact('name', 'category', 'package', 'installed', 'candidate', 'available');
        }

        return $rows;
    }

    public function install(string $package, string $candidate, callable $heartbeat): void
    {
        $row = $this->packages()[$package] ?? null;
        if (!$row || !$candidate || $candidate !== $row['candidate']) {
            throw new \RuntimeException('Paket adayı değişti. Kataloğu yenileyin.');
        }
        if (!$row['available']) {
            return;
        }
        $process = new Process(['/usr/bin/sudo', '-n', '/usr/local/sbin/panelix-package', $package, $candidate]);
        $process->setTimeout(1800);
        $process->disableOutput();
        $process->start();
        while ($process->isRunning()) {
            $heartbeat();
            $process->checkTimeout();
            sleep(2);
        }
        if (!$process->isSuccessful() || ($this->packages()[$package]['installed'] ?? null) !== $candidate) {
            throw new \RuntimeException('Paket kurulumu doğrulanamadı. Paket yöneticisi kayıtlarını ve paket yardımcısını kontrol edin.');
        }
    }
}
