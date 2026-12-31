<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

final class UpdateLog
{
    private const STAGES = [
        'verifying' => 'İmza denetleniyor',
        'downloading' => 'Paket indiriliyor ve doğrulanıyor',
        'verified' => 'Paket doğrulandı. Kurulum başlatılmadı.',
        'backup' => 'Yedek alınıyor',
        'installing' => 'Kuruluyor',
        'completed' => 'Güncelleme tamamlandı.',
        'failed' => 'Güncelleme başarısız.',
    ];

    public static function entries(string $log): array
    {
        $rows = [];
        foreach (preg_split('/\r\n?|\n/', trim($log)) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $line = preg_replace('~(https?://)[^/\s]+@|(?:password|passwd|token|secret|authorization|api[_-]?key)\s*[:=]\s*.*~i', '[redacted]', $line);
            $time = null;
            if (preg_match('/^\[(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:Z|[+-]\d\d:\d\d))\]\s*(.*)$/', $line, $match)) {
                $time = strtotime($match[1]) ?: null;
                $line = $match[2];
            }
            $message = $line;
            $version = null;
            $level = 'info';
            if (preg_match('/^(\d+\.\d+\.\d+) (\w+)$/', $line, $match) && isset(self::STAGES[$match[2]])) {
                $version = $match[1];
                $message = self::STAGES[$match[2]];
                $level = match ($match[2]) {
                    'completed', 'verified' => 'success',
                    'failed' => 'error',
                    default => 'info',
                };
            } elseif (str_contains($line, 'Previous update failed: installed APP_VERSION contained CRLF')) {
                $message = 'Önceki sürüm okuma hatası düzeltildi. Kurulum yapılmadan paket denetleniyor.';
                $level = 'warning';
            } elseif (str_contains($line, 'Signed release and package checks passed')) {
                $message = 'İmza ve paket kontrolleri başarılı.';
                $level = 'success';
            } elseif (str_ends_with($line, 'release.tgz: OK')) {
                $message = 'Paketin SHA-256 özeti doğrulandı.';
                $level = 'success';
            } elseif (preg_match('/^Installed: ([\d.]+), requested: ([\d.]+)$/', $line, $match)) {
                $message = 'Panelix '.$match[1].' → '.$match[2];
            } elseif (preg_match('/\b(failed|error|invalid|mismatch|fatal|denied)\b/i', $line)) {
                $level = 'error';
            } elseif (preg_match('/\b(warn|warning|unavailable)\b/i', $line)) {
                $level = 'warning';
            }
            $rows[] = compact('level', 'time', 'message', 'version', 'line');
        }

        return array_reverse(array_slice($rows, -250));
    }
}
