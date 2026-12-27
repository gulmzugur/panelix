<?php

declare(strict_types=1);

namespace App\Module\Redis\Service;

use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;

class RedisClient
{
    public const SETTINGS = ['maxmemory', 'maxmemory-policy', 'appendonly', 'save', 'timeout', 'tcp-keepalive'];

    public function __construct(private readonly CommandExecutor $executor)
    {
    }

    /**
     * INFO çıktısı — bölüm başlıklarına (# section) göre gruplanmış key=>value map.
     */
    public function info(?string $section = null): array
    {
        $arguments = '--raw INFO';

        if ($section !== null) {
            if (preg_match('/^[a-zA-Z0-9_]{1,32}$/D', $section) !== 1) {
                throw new \InvalidArgumentException('Invalid INFO section.');
            }

            $arguments .= ' ' . $section;
        }

        $output = $this->run($arguments);

        $sections = [];
        $current = 'misc';

        foreach (preg_split('/\r?\n/', $output) as $line) {
            $line = rtrim($line, "\r");

            if ($line === '') {
                continue;
            }

            if (str_starts_with($line, '#')) {
                $current = strtolower(trim(ltrim($line, '# ')));
                $sections[$current] = $sections[$current] ?? [];
                continue;
            }

            $parts = explode(':', $line, 2);

            if (count($parts) !== 2) {
                continue;
            }

            $sections[$current][$parts[0]] = $parts[1];
        }

        return $sections;
    }

    /**
     * Keyspace özeti: [0 => ['keys' => n, 'expires' => n, 'avgTtl' => n], ...]
     */
    public function keyspace(array $keyspace): array
    {
        $result = [];

        foreach ($keyspace as $key => $raw) {
            if (!preg_match('/^db([0-9]+)$/D', $key, $match)) {
                continue;
            }

            $db = (int) $match[1];
            $parsed = ['keys' => 0, 'expires' => 0, 'avgTtl' => 0];

            if (preg_match('/keys=(\d+)/', $raw, $m)) {
                $parsed['keys'] = (int)$m[1];
            }

            if (preg_match('/expires=(\d+)/', $raw, $m)) {
                $parsed['expires'] = (int)$m[1];
            }

            if (preg_match('/avg_ttl=(\d+)/', $raw, $m)) {
                $parsed['avgTtl'] = (int)$m[1];
            }

            $result[$db] = $parsed;
        }

        ksort($result);

        return $result;
    }

    /**
     * CONFIG GET — pattern eşleşen [key => value] map.
     */
    public function config(string $pattern = '*'): array
    {
        if (preg_match('/^[a-zA-Z0-9.*?\[\]-]{1,128}$/D', $pattern) !== 1) {
            throw new \InvalidArgumentException('Invalid config pattern.');
        }

        $config = [];
        foreach (self::SETTINGS as $name) {
            if (!fnmatch($pattern, $name)) {
                continue;
            }

            $output = $this->run('--raw CONFIG GET '.$name);
            [$key, $value] = array_pad(preg_split('/\r?\n/', $output, 2), 2, '');
            if ($key === $name) {
                $config[$name] = $value;
            }
        }

        return $config;
    }

    /**
     * CONFIG SET — çalışma zamanı ayarı (kalıcılığı yoktur; kalıcı olması
     * için redis.conf'un elle güncellenmesi gerekir).
     */
    public function setConfig(string $name, string $value): void
    {
        if (!in_array($name, self::SETTINGS, true) || strpbrk($value, "\r\n\0") !== false) {
            throw new \InvalidArgumentException('Invalid Redis setting or value.');
        }

        $result = $this->run(sprintf('--raw CONFIG SET %s %s', escapeshellarg($name), escapeshellarg($value)));
        if ($result !== 'OK') {
            throw new \RuntimeException('Redis rejected the configuration change.');
        }
    }

    public function dbsize(int $db = 0): int
    {
        $client = self::connect($db);
        try {
            $size = $client->dbSize();
            if (!is_int($size)) {
                throw new \RuntimeException('Redis veritabanı boyutu okunamadı.');
            }

            return $size;
        } finally {
            $client->close();
        }
    }

    public function flushDb(int $db): void
    {
        $client = self::connect($db);
        try {
            if ($client->flushDB() !== true) {
                throw new \RuntimeException('Redis did not confirm FLUSHDB.');
            }
        } finally {
            $client->close();
        }
    }

    // redis-cli -n can continue on DB 0 after SELECT fails.
    public static function connect(int $db, string $user = 'default', #[\SensitiveParameter] ?string $password = null): \Redis
    {
        self::index((string) $db);
        if (!extension_loaded('redis')) {
            throw new \RuntimeException('Bu işlem için PHP Redis uzantısı gereklidir.');
        }

        $client = new \Redis();
        try {
            if (!$client->connect('127.0.0.1', 6379, 2.0, null, 0, 2.0)
                || ($password !== null && !$client->auth([$user, $password]))
                || !$client->select($db) || $client->getDBNum() !== $db) {
                throw new \RuntimeException('Redis veritabanı seçilemedi.');
            }

            return $client;
        } catch (\Throwable $error) {
            if ($client->isConnected()) {
                $client->close();
            }

            throw $error;
        }
    }

    /**
     * Ping — servis sağlık kontrolü.
     */
    public function ping(): bool
    {
        try {
            return trim($this->run('--raw PING')) === 'PONG';
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function index(string $db): int
    {
        if (!preg_match('/^(?:[0-9]|1[0-5])$/D', $db)) {
            throw new \InvalidArgumentException('Database index must be between 0 and 15.');
        }

        return (int) $db;
    }

    private function run(string $arguments): string
    {
        $command = new Command();
        $command->setName('RedisCli');
        $command->setCommand(sprintf('/usr/bin/sudo /usr/bin/redis-cli %s', $arguments));

        $this->executor->execute($command, 30);

        $output = (string) $command->output();
        if (preg_match('/^(?:[A-Z]+ |\(error\) )/', $output)) {
            throw new \RuntimeException('Redis komutu reddedildi.');
        }

        return $output;
    }
}
