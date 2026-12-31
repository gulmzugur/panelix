<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Application;

use App\Module\AiAssistant\Capability\Web\FileChanges;
use App\Module\FileManager\Service\Files;
use App\Module\Site\Entity\Domain;
use App\Shared\Security\Credentials;
use Symfony\Component\Process\Process;

final class WordPress
{
    public function __construct(private readonly Files $files)
    {
    }

    public function run(Domain $site, array $step, #[\SensitiveParameter] string $password): string
    {
        $wp = is_executable('/usr/local/bin/wp') ? '/usr/local/bin/wp' : '/usr/bin/wp';
        if ($site->type() !== 'php' || !is_executable($wp)) {
            throw new \DomainException('PHP sitesi ve WP-CLI kurulumu gerekiyor.');
        }
        $base = dirname(FileChanges::path($site, 'index.php'));
        $path = $this->files->resolve($site, $base);
        $this->files->validate($site, $path);
        $invoke = static function (array $args, #[\SensitiveParameter] ?string $input = null) use ($wp, $site, $path): string {
            $process = new Process(['/usr/bin/sudo', '-n', '-H', '-u', $site->user(), '--', '/usr/bin/php', $wp, '--path='.$path,
                '--skip-plugins', '--skip-themes', '--no-color', ...$args], '/', null, $input, 180);
            $process->run();
            if (!$process->isSuccessful()) {
                throw new \DomainException('WP-CLI işlemi tamamlanamadı. Siteyi ve wp-config.php ayarlarını kontrol edin.');
            }
            return trim($process->getOutput());
        };
        if ($step['type'] === 'install') {
            if (!Credentials::valid($password, 12) || preg_match('/[\r\n]/', $password)
                || !$this->files->stat($site, $base.'/wp-config.php') || $this->files->stat($site, $base.'/index.php')) {
                throw new \DomainException('Kurulum için wp-config.php hazırlanmış, index.php içermeyen bir site ve yeni yönetici parolası gerekiyor.');
            }
            $invoke(['core', 'download']);
            $invoke(['core', 'verify-checksums']);
            $invoke(['core', 'install', '--url=https://'.$site->getDomainName(), '--title='.$site->getDomainName(),
                '--admin_user='.$step['name'], '--admin_email='.$step['text'], '--skip-email', '--prompt=admin_password'], $password."\n");
        } elseif ($step['type'] === 'update') {
            $invoke(['core', 'update']);
            $invoke(['core', 'update-db']);
        }
        $invoke(['core', 'is-installed']);
        $version = $invoke(['core', 'version']);
        if (!preg_match('/^\d+(?:\.\d+){1,3}$/D', $version)) {
            throw new \RuntimeException();
        }
        return 'WordPress · '.$version;
    }
}
