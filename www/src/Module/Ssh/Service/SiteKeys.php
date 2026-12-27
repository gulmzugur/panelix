<?php

declare(strict_types=1);

namespace App\Module\Ssh\Service;

use App\Module\Site\Entity\Domain;
use Symfony\Component\Process\Process;

class SiteKeys
{
    public static function lines(?string $keys): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $keys)), 'strlen'));
    }

    public function append(array $keys, string $label, string $key): array
    {
        $label = trim($label);
        if ($label === '' || mb_strlen($label) > 80 || strlen($key) > 8192
            || preg_match('/[\x00-\x1f\x7f]/', $label.$key)
            || !preg_match('~^(ssh-ed25519|ssh-rsa|ecdsa-sha2-nistp(?:256|384|521)|sk-ssh-ed25519@openssh.com|sk-ecdsa-sha2-nistp256@openssh.com) +([A-Za-z0-9+/]+=*)(?: +.*)?$~D', trim($key), $m)) {
            throw new \InvalidArgumentException('Etiket ve tek satırlık OpenSSH açık anahtarı girin.');
        }
        $line = $m[1].' '.$m[2].' '.$label;
        $check = new Process(['/usr/bin/ssh-keygen', '-l', '-f', '-'], null, null, $line."\n", 5);
        if ($check->run() !== 0) {
            throw new \InvalidArgumentException('Açık anahtar geçersiz.');
        }
        foreach ($keys as $existing) {
            if (in_array($m[2], preg_split('/\s+/', $existing), true)) {
                throw new \InvalidArgumentException('Bu anahtar zaten kayıtlı.');
            }
        }
        $keys[] = $line;

        return $keys;
    }

    public function replace(Domain $domain, array $before, array $after): void
    {
        $user = $domain->user();
        if (!$user || $user === 'root' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/D', $user)
            || !preg_match('~^/home/(?:[a-z0-9-]+/)?'.preg_quote($user, '~').'$~D', $domain->userHome())) {
            throw new \RuntimeException('Site kullanıcı dizini geçersiz.');
        }
        // Write under the site identity. Never overwrite a file edited outside the panel.
        $script = <<<'PHP'
            [$before, $after] = json_decode(stream_get_contents(STDIN), true, 4, JSON_THROW_ON_ERROR);
            umask(0077);
            $dir = $argv[1].'/.ssh';
            if (is_link($dir) || (!is_dir($dir) && !mkdir($dir, 0700))) exit(1);
            $lock = fopen($dir.'/.panelix-keys.lock', 'c');
            if (!$lock || !flock($lock, LOCK_EX)) exit(1);
            $file = $dir.'/authorized_keys';
            if (is_link($file)) exit(1);
            $current = file_exists($file) ? file($file, FILE_IGNORE_NEW_LINES) : [];
            if ($current === false || array_values(array_filter(array_map('trim', $current), 'strlen')) !== $before) exit(2);
            $tmp = tempnam($dir, 'panelix-');
            if (!$tmp || dirname($tmp) !== $dir) exit(1);
            $content = $after ? implode("\n", $after)."\n" : '';
            if (file_put_contents($tmp, $content) !== strlen($content) || !chmod($tmp, 0600) || !rename($tmp, $file)) {
                unlink($tmp);
                exit(1);
            }
            PHP;
        $process = new Process(['/usr/bin/sudo', '-n', '-u', $user, '--', '/usr/bin/php', '-r', $script, '--', $domain->userHome()],
            null, null, json_encode([$before, $after], JSON_THROW_ON_ERROR), 10);
        if ($process->run() === 2) {
            throw new \RuntimeException('Anahtar dosyası panel dışında değişmiş.');
        }
        if (!$process->isSuccessful()) {
            throw new \RuntimeException('Anahtar dosyası yazılamadı.');
        }
    }
}
