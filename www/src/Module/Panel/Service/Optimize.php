<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use Symfony\Component\Process\Process;

final class Optimize
{
    public function run(string $target): string
    {
        if (!in_array($target, ['server', 'disk'], true)) {
            throw new \InvalidArgumentException('Geçersiz optimizasyon hedefi.');
        }

        $process = new Process(['/usr/bin/sudo', '-n', '/usr/local/sbin/panelix-optimize', $target]);
        $process->setTimeout(45);
        try {
            $status = $process->run();
        } catch (\Symfony\Component\Process\Exception\ExceptionInterface $error) {
            throw new \RuntimeException('Optimizasyon tamamlanamadı.', 0, $error);
        }
        if ($status !== 0) {
            throw new \RuntimeException('Optimizasyon tamamlanamadı.');
        }

        if ($target === 'disk') {
            return 'Kök dosya sisteminde TRIM tamamlandı.';
        }

        return trim($process->getOutput()) === 'applied'
            ? 'Nginx sıkıştırma ayarları güncellendi ve yapılandırma doğrulandı.'
            : 'Değiştirilecek varsayılan Nginx ayarı bulunamadı.';
    }
}
