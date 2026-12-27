<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Service;

use App\Module\Monitoring\Command\TailCommand;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\Command\CheckIfFileExistsCommand;
use App\Shared\System\CommandExecutor;

/**
 * Log okuma servisi — access/error/php-fpm/syslog/auth/firewall logları.
 * Satır bazlı filtreleme ve tail desteği.
 */
class LogReader
{
    private const SYSTEM_LOGS = [
        'system' => '/var/log/syslog',
        'auth' => '/var/log/auth.log',
        'nginx-error' => '/var/log/nginx/error.log',
        'ufw' => '/var/log/ufw.log',
        'fail2ban' => '/var/log/fail2ban.log',
        'mail' => '/var/log/mail.log',
    ];

    public function __construct(private readonly CommandExecutor $commandExecutor = new CommandExecutor())
    {
    }

    public function availableSystemLogs(): array
    {
        $logs = [];

        foreach (self::SYSTEM_LOGS as $key => $path) {
            $command = new CheckIfFileExistsCommand();
            $command->setFile($path);

            try {
                $this->commandExecutor->execute($command, 5);
                $logs[] = ['key' => $key, 'path' => $path, 'available' => $command->successful()];
            } catch (\Exception $e) {
                $logs[] = ['key' => $key, 'path' => $path, 'available' => false];
            }
        }

        return $logs;
    }

    public function readSystemLog(string $log, int $lines = 100): string
    {
        $path = self::SYSTEM_LOGS[$log] ?? null;

        if ($path === null) {
            throw new \InvalidArgumentException(sprintf('Unknown system log "%s"', $log));
        }

        $command = new TailCommand();
        $command->setFile($path);
        $command->setNumberOfLines(min(2000, max(10, $lines)));

        try {
            $this->commandExecutor->execute($command, 20);

            return $command->output() ?? '';
        } catch (\Exception $e) {
            return '';
        }
    }

    public function readDomainLog(Domain $domain, string $type, int $lines = 100): string
    {
        $path = $this->domainLogPath($domain, $type) ?? throw new \InvalidArgumentException('Invalid site log.');
        $result = $this->readSite($domain, $path, -1);
        if ($result === null) {
            return '';
        }

        $text = rtrim($result['bytes'], "\r\n");
        $rows = explode("\n", $text);

        return mb_scrub(implode("\n", array_slice($rows, -min(2000, max(10, $lines)))), 'UTF-8');
    }

    public function tailDomain(Domain $site, string $type, int $offset): ?array
    {
        $path = $this->domainLogPath($site, $type);
        if ($path === null) {
            return null;
        }

        $offset = max(0, $offset);
        $result = $this->readSite($site, $path, $offset);
        if ($result === null) {
            return ['path' => $path, 'offset' => $offset, 'content' => '', 'truncated' => false];
        }

        $truncated = $offset > $result['size'];

        return ['path' => $path] + $this->chunk($result['bytes'], $truncated ? 0 : $offset, $result['size'], $truncated);
    }

    /** @return array{size: int, bytes: string}|null */
    private function readSite(Domain $site, string $path, int $offset): ?array
    {
        // Use the site's permissions and the same open file for size and content.
        $script = <<<'PHP'
            [, $path, $offset] = $argv;
            if (realpath($path) !== $path || !is_file($path)) exit(1);
            $stream = @fopen($path, 'rb');
            if (!$stream) exit(1);
            $size = fstat($stream)['size'];
            $offset = (int) $offset;
            $start = $offset < 0 ? max(0, $size - 1048576) : ($offset > $size ? 0 : $offset);
            if (fseek($stream, $start) !== 0) exit(1);
            $length = min($size - $start, $offset < 0 ? 1048576 : 262144);
            $bytes = $length ? stream_get_contents($stream, $length) : '';
            if ($bytes === false) exit(1);
            echo $size.':'.base64_encode($bytes);
            PHP;
        $command = new Command();
        $command->setName('SiteLog');
        $command->setCommand(sprintf(
            '/usr/bin/sudo -n -u %s /usr/bin/php -r %s -- %s %d',
            escapeshellarg($site->user()),
            escapeshellarg($script),
            escapeshellarg($path),
            $offset,
        ));
        try {
            $this->commandExecutor->execute($command, 20);
        } catch (\RuntimeException) {
            return null;
        }

        [$size, $encoded] = array_pad(explode(':', (string) $command->output(), 2), 2, null);
        if (!ctype_digit($size) || $encoded === null) {
            return null;
        }
        $bytes = base64_decode($encoded, true);

        return $bytes === false ? null : ['size' => (int) $size, 'bytes' => $bytes];
    }

    /**
     * Satır filtreleme: metin, status code, IP.
     */
    public function filterLines(string $content, string $search = '', string $statusCode = '', string $ip = ''): array
    {
        $lines = preg_split('/\r?\n/', $content);
        $result = [];

        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }

            if ($search !== '' && stripos($line, $search) === false) {
                continue;
            }

            if ($ip !== '' && stripos($line, $ip) === false) {
                continue;
            }

            if ($statusCode !== '' && !preg_match('/\s' . preg_quote($statusCode, '/') . '\s/', $line)) {
                continue;
            }

            $result[] = $line;
        }

        return $result;
    }

    // -------------------------------------------------------------------------
    // Canlı log takibi
    // -------------------------------------------------------------------------

    /**
     * Dosyanın byte boyutu.
     */
    public function fileSize(string $path): int
    {
        if (!in_array($path, self::SYSTEM_LOGS, true)) {
            throw new \InvalidArgumentException('Invalid system log.');
        }

        $command = new Command();
        $command->setName('LogFileSize');
        $command->setCommand(sprintf(
            '/usr/bin/sudo /usr/bin/stat -c %%s %s 2>/dev/null || echo 0',
            escapeshellarg($path)
        ));

        try {
            $this->commandExecutor->execute($command, 10);
        } catch (\Exception $e) {
            return 0;
        }

        return (int)trim($command->output() ?? '0');
    }

    /**
     * offset'ten itibaren yeni satırları okur (canlı takip için polling).
     *
     * @return array{offset: int, content: string, truncated: bool}
     */
    public function tailSince(string $path, int $offset = 0): array
    {
        $size = $this->fileSize($path);
        $truncated = $offset > $size;
        $offset = $truncated ? 0 : max(0, $offset);
        $content = '';

        if ($offset < $size) {
            // CommandExecutor çıktıyı kırptığı için satır sonlarını kodlayarak koru.
            $command = new Command();
            $command->setName('LogTailSince');
            $command->setCommand(sprintf(
                '/usr/bin/sudo /usr/bin/tail -c +%d -- %s | /usr/bin/head -c %d | /usr/bin/base64 -w 0',
                $offset + 1,
                escapeshellarg($path),
                min(262144, $size - $offset),
            ));

            try {
                $this->commandExecutor->execute($command, 20);
                $bytes = base64_decode((string) $command->output(), true);
                if (false !== $bytes) {
                    return $this->chunk($bytes, $offset, $size, $truncated);
                }
            } catch (\Exception) {
                // Geçici okuma hatasında aynı konumdan devam et.
            }
        }

        return compact('offset', 'content', 'truncated');
    }

    private function chunk(string $bytes, int $offset, int $size, bool $truncated): array
    {
        if ($offset + strlen($bytes) < $size) {
            $bytes = preg_replace('/(?:[\xC2-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF4][\x80-\xBF]{0,2})$/D', '', $bytes);
        }
        $offset += strlen($bytes);
        $content = mb_scrub($bytes, 'UTF-8');

        return compact('offset', 'content', 'truncated');
    }

    public function systemLogPath(string $log): ?string
    {
        return self::SYSTEM_LOGS[$log] ?? null;
    }

    public function domainLogPath(Domain $domain, string $type): ?string
    {
        $user = $domain->user();
        if (!$user || 'root' === strtolower($user) || !preg_match('/^[a-z_][a-z0-9_.-]*$/iD', $user)) {
            return null;
        }

        return [
            'access' => sprintf('%s/logs/nginx/access.log', $domain->userHome()),
            'error' => sprintf('%s/logs/nginx/error.log', $domain->userHome()),
            'php' => sprintf('%s/logs/php/error.log', $domain->userHome()),
        ][$type] ?? null;
    }
}