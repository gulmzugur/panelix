<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Symfony\Component\Process\Process;

final class PackageCatalog
{
    private const PACKAGES = [
        'php-fpm' => ['PHP FPM', 'Çalışma ortamı'],
        'php8.6-fpm' => ['PHP 8.6 FPM', 'Çalışma ortamı'],
        'php8.5-fpm' => ['PHP 8.5 FPM', 'Çalışma ortamı'],
        'php8.4-fpm' => ['PHP 8.4 FPM', 'Çalışma ortamı'],
        'php8.3-fpm' => ['PHP 8.3 FPM', 'Çalışma ortamı'],
        'php8.2-fpm' => ['PHP 8.2 FPM', 'Çalışma ortamı'],
        'nodejs' => ['Node.js', 'Çalışma ortamı'],
        'python3' => ['Python', 'Çalışma ortamı'],
        'golang-go' => ['Go', 'Çalışma ortamı'],
        'mariadb-server' => ['MariaDB', 'Veritabanı'],
        'postgresql' => ['PostgreSQL', 'Veritabanı'],
        'redis-server' => ['Redis', 'Veritabanı'],
        'mongodb-org' => ['MongoDB', 'Veritabanı'],
        'docker-ce' => ['Docker', 'Altyapı'],
        'docker-compose-plugin' => ['Docker Compose', 'Altyapı'],
        'supervisor' => ['Supervisor', 'Altyapı'],
        'postfix' => ['Postfix', 'Posta'],
        'dovecot-core' => ['Dovecot', 'Posta'],
        'fail2ban' => ['Fail2Ban', 'Güvenlik'],
        'pure-ftpd' => ['Pure-FTPd', 'Altyapı'],
        'phpmyadmin' => ['phpMyAdmin', 'Araç'],
    ];

    public function __construct(private readonly CommandExecutor $executor)
    {
    }

    public function packages(): array
    {
        $probe = new Command();
        $probe->setName('PackageCatalog');
        $probe->setCommand('LC_ALL=C /usr/bin/apt-cache policy '.implode(' ', array_keys(self::PACKAGES)));
        $versions = [];
        try {
            $this->executor->execute($probe, 25);
            $output = (string) $probe->output();
            preg_match_all('/^([a-z0-9.-]+):\s+Installed:\s+(\S+)\s+Candidate:\s+(\S+)/m', $output, $matches, PREG_SET_ORDER);
            foreach ($matches as [, $package, $installed, $candidate]) {
                $versions[$package] = [$installed === '(none)' ? null : $installed, $candidate === '(none)' ? null : $candidate];
            }
        } catch (\Exception) {
            // Missing APT metadata must never be treated as a successful install.
        }
        $rows = [];
        foreach (self::PACKAGES as $package => [$name, $category]) {
            [$installed, $candidate] = $versions[$package] ?? [null, null];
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
        if (!$process->isSuccessful() || $this->packages()[$package]['installed'] !== $candidate) {
            throw new \RuntimeException('Paket kurulumu doğrulanamadı. APT kayıtlarını ve paket yardımcısını kontrol edin.');
        }
    }
}
