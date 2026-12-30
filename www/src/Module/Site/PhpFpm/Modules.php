<?php

declare(strict_types=1);

namespace App\Module\Site\PhpFpm;

use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;

final class Modules
{
    private const OPTIONAL = ['apcu', 'bcmath', 'calendar', 'exif', 'ftp', 'imagick', 'memcached', 'soap', 'sockets', 'xsl'];

    public static function list(?string $version): array
    {
        if (!$version || !preg_match('/^[0-9]+\.[0-9]+$/D', $version)) {
            return [];
        }

        $root = '/etc/php/'.$version;
        $enabled = [];
        foreach (glob($root.'/fpm/conf.d/*.ini') ?: [] as $file) {
            $enabled[] = preg_replace('/^\d+-/', '', basename($file, '.ini'));
        }
        $modules = [];
        foreach (glob($root.'/mods-available/*.ini') ?: [] as $file) {
            $name = basename($file, '.ini');
            $modules[$name] = [
                'enabled' => in_array($name, $enabled, true),
                'optional' => in_array($name, self::OPTIONAL, true),
            ];
        }

        return $modules;
    }

    public static function update(CommandExecutor $executor, string $version, array $changes): void
    {
        $modules = self::list($version);
        $arguments = [$version];
        foreach ($changes as $name => $state) {
            if (!($modules[$name]['optional'] ?? false) || !in_array($state, ['on', 'off'], true)
                || $modules[$name]['enabled'] === ('on' === $state)) {
                throw new \InvalidArgumentException();
            }
            $arguments[] = $state.':'.$name;
        }
        if (!$changes) {
            throw new \InvalidArgumentException();
        }

        $command = new Command();
        $command->setName('PhpModules');
        $command->setCommand('/usr/bin/sudo -n /usr/local/sbin/panelix-modules '.implode(' ', array_map('escapeshellarg', $arguments)));
        $executor->execute($command);
    }
}
