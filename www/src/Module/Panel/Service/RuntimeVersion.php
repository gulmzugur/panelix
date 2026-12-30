<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Module\Panel\Entity\Config;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class RuntimeVersion
{
    public const TARGETS = [
        'php' => ['PHP', 'php-fpm', 'php'],
        'nodejs' => ['Node.js', 'nodejs', 'nodedotjs'],
        'python' => ['Python', 'python3', 'python'],
        'go' => ['Go', 'golang-go', 'go'],
    ];

    private const GO = 'if [ -x /usr/local/bin/go ]; then /usr/local/bin/go version; elif [ -x /usr/local/go/bin/go ]; then /usr/local/go/bin/go version; else /usr/bin/go version; fi';

    private const FALLBACKS = ['php' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, 'nodejs' => '22', 'python' => '3.12', 'go' => '1.27'];

    public function __construct(private readonly CommandExecutor $commands, private readonly EntityManagerInterface $em)
    {
    }

    /** Defaults are read when the site form opens. Existing domain records stay unchanged. */
    public static function defaults(EntityManagerInterface $em): array
    {
        $defaults = self::FALLBACKS;
        foreach ($em->getRepository(Config::class)->findBy(['configKey' => [
            'runtime.php', 'runtime.nodejs', 'runtime.python', 'runtime.go',
        ]]) as $setting) {
            $defaults[substr($setting->configKey(), 8)] = $setting->configValue();
        }

        return $defaults;
    }

    public function installed(string $type): array
    {
        if ($type === 'go') {
            $versions = array_filter([$this->go()]);
            foreach (glob('/opt/panelix-runtimes/go*.*') ?: [] as $folder) {
                if (preg_match('~/go(\d+\.\d+)$~D', $folder, $match) && is_executable($folder.'/bin/go')) {
                    $versions[] = $match[1];
                }
            }
            rsort($versions, SORT_NATURAL);

            return array_values(array_unique($versions));
        }
        $command = new Command();
        $command->setName('InstalledRuntime:'.$type);
        $command->setCommand(match ($type) {
            'php' => 'for f in /usr/sbin/php-fpm[0-9]*; do if [ -x "$f" ]; then echo "$f"; fi; done',
            'nodejs' => 'for f in /usr/bin/node /opt/panelix-runtimes/node-[0-9]*/bin/node; do if [ -x "$f" ]; then "$f" --version; fi; done',
            'python' => 'for f in /usr/bin/python3.[0-9]* /opt/panelix-runtimes/bin/python3.[0-9]*; do if [ -x "$f" ]; then echo "$f"; fi; done',
        });
        try {
            $this->commands->execute($command, 5);
        } catch (\Exception) {
            return [];
        }
        preg_match_all(match ($type) {
            'php' => '~^/usr/sbin/php-fpm(\d+\.\d+)$~m',
            'nodejs' => '~^v(\d+)\.\d+\.\d+$~m',
            'python' => '~^/(?:usr|opt/panelix-runtimes)/bin/python(3\.\d+)$~m',
        }, trim((string) $command->output()), $matches);
        $versions = array_unique($matches[1]);
        rsort($versions, SORT_NATURAL);

        return $versions;
    }

    /** @param list<string>|null $installed */
    public function preferred(string $type, ?array $installed = null): ?string
    {
        $installed ??= $this->installed($type);
        if (!$installed) {
            return $installed[0] ?? null;
        }

        $configured = self::defaults($this->em)[$type];

        return in_array($configured, $installed, true) ? $configured : $installed[0];
    }

    public function setDefault(string $type, string $version): void
    {
        if (!isset(self::FALLBACKS[$type]) || !in_array($version, $this->installed($type), true)) {
            throw new BadRequestHttpException('Kurulu bir sürüm seçin.');
        }
        $key = 'runtime.'.$type;
        $config = $this->em->getRepository(Config::class)->findOneBy(['configKey' => $key]) ?? new Config();
        $config->setConfigKey($key);
        $config->setConfigValue($version);
        $this->em->persist($config);
        $this->em->flush();
    }

    public function go(): string
    {
        $command = new Command();
        $command->setName('GoVersion');
        $command->setCommand(self::GO);
        try {
            $this->commands->execute($command, 3);
            if (preg_match('/\bgo(\d+\.\d+)/', (string) $command->output(), $matches)) {
                return $matches[1];
            }
        } catch (\Exception) {
            // Sites can outlive an uninstalled runtime.
        }

        return '';
    }

    /**
     * @return list<array{name: string, version: ?string, command: string}>
     */
    public function details(): array
    {
        $probes = [
            'PHP' => '/usr/bin/php -r "echo PHP_VERSION;"',
            'Node.js' => 'if [ -x /usr/local/bin/node ]; then /usr/local/bin/node --version; else /usr/bin/node --version; fi',
            'Python' => '/usr/bin/python3 --version',
            'Go' => self::GO,
            'Redis' => '/usr/bin/redis-server --version',
            'Docker' => '/usr/bin/docker --version',
            'Nginx' => '/usr/sbin/nginx -v',
            'MariaDB' => 'if [ -x /usr/bin/mariadb ]; then /usr/bin/mariadb --version; else /usr/bin/sudo -n /usr/bin/docker exec panelix-mariadb mariadbd --version; fi',
        ];

        $runtimes = [];

        foreach ($probes as $name => $cmd) {
            $command = new Command();
            $command->setName('RuntimeProbe:'.$name);
            $command->setCommand($cmd.' 2>&1');

            try {
                $this->commands->execute($command, 15);
                $version = trim($command->output() ?? '');

                if ($version === '') {
                    $version = null;
                }
            } catch (\Exception) {
                $version = null;
            }

            $runtimes[] = [
                'name' => $name,
                'version' => $version,
                'command' => $name === 'Go' ? 'go version' : explode(' ', $cmd)[0],
            ];
        }

        return $runtimes;
    }
}
