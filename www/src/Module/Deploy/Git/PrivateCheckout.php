<?php

declare(strict_types=1);

namespace App\Module\Deploy\Git;

use App\Module\Deploy\Entity\Deployment;
use App\Module\Deploy\Entity\DeploySettings;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * The site receives an archive only. Neither its Git config nor its processes
 * have access to the panel's provider credentials.
 */
final class PrivateCheckout
{
    public static function export(DeploySettings $settings, Deployment $deployment, #[\SensitiveParameter] string $token, string $user, string $destination): void
    {
        if (!$settings->usePanelCredentials() || $token === '' || !preg_match('/^[a-z_][a-z0-9_-]*$/iD', $user) || $user === 'root') {
            throw new \RuntimeException('Özel depo erişimi yapılandırılmadı.');
        }
        $work = sys_get_temp_dir().'/panelix-'.bin2hex(random_bytes(16));
        if (!mkdir($work, 0700)) {
            throw new \RuntimeException('Geçici dizin açılamadı.');
        }
        try {
            $env = ['HOME' => $work, 'GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_TERMINAL_PROMPT' => '0'];
            $git = static function (array $args, #[\SensitiveParameter] array $extra = []) use ($work, $env): string {
                $process = new Process(['/usr/bin/git', ...$args], $work, $env + $extra, null, 300);
                if ($process->run() !== 0) {
                    throw new \RuntimeException('Depo veya sürüm okunamadı.');
                }
                return trim($process->getOutput());
            };
            $git(['-c', 'credential.helper=', '-c', 'http.followRedirects=false', 'clone', '--bare',
                '--branch', $settings->branch(), '--', $settings->repositoryUrl(), 'repository'], [
                'GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'http.extraHeader',
                'GIT_CONFIG_VALUE_0' => 'Authorization: Basic '.base64_encode('oauth2:'.$token),
            ]);
            $ref = $deployment->revision() ?? 'HEAD';
            $sha = $git(['-C', 'repository', 'rev-parse', '--verify', '--end-of-options', $ref.'^{commit}']);
            $deployment->setCommitHash($sha);
            $deployment->setCommitMessage(mb_substr($git(['-C', 'repository', 'log', '-1', '--format=%s', $sha]), 0, 255));
            $git(['-C', 'repository', 'archive', '--format=tar', '--output='.$work.'/release.tar', $sha]);

            $sudo = ['/usr/bin/sudo', '-n', '-u', $user, '--'];
            $mkdir = new Process([...$sudo, '/bin/mkdir', '-p', dirname($destination)]);
            $create = new Process([...$sudo, '/bin/mkdir', $destination]);
            if ($mkdir->run() !== 0 || $create->run() !== 0) {
                throw new \RuntimeException('Yayın dizini oluşturulamadı.');
            }
            $stream = fopen($work.'/release.tar', 'rb');
            if (!$stream) {
                throw new \RuntimeException('Yayın arşivi açılamadı.');
            }
            try {
                $tar = new Process([...$sudo, '/bin/tar', '--no-same-owner', '-xf', '-', '-C', $destination], null, null, $stream, 120);
                if ($tar->run() !== 0) {
                    throw new \RuntimeException('Yayın arşivi açılamadı.');
                }
            } finally {
                fclose($stream);
            }
        } finally {
            (new Filesystem())->remove($work);
        }
    }
}
