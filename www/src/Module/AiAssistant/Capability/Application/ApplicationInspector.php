<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Application;

use App\Module\AiAssistant\Capability\Web\FileChanges;
use App\Module\FileManager\Service\Files;
use App\Module\Site\Entity\Domain;

final class ApplicationInspector
{
    // Fixed markers only. Do not open manifests, execute application code or follow links.
    private const PROFILES = [
        'WordPress' => ['php', ['wp-admin', 'wp-includes'], ['wp-config.php', 'wp-content'], 'Güncellemeden önce yedeği doğrulayın ve WP-CLI ile durumu kontrol edin.'],
        'Joomla' => ['php', ['administrator', 'components', 'libraries'], ['configuration.php'], 'Yönetim panelinden eklenti uyumluluğunu kontrol edin.'],
        'Drupal' => ['php', ['core', 'sites', 'modules'], ['index.php'], 'Composer bağımlılıklarını ve sites dizininin izinlerini kontrol edin.'],
        'Laravel' => ['php', ['artisan', 'bootstrap'], ['vendor', 'storage', 'public'], 'Yayın kökünü public dizinine yönlendirin. Kuyruk kullanıyorsanız Supervisor ve zamanlayıcıyı kontrol edin.'],
        'Symfony' => ['php', ['symfony.lock', 'config'], ['vendor', 'public'], 'Yayın kökünü public dizinine yönlendirin ve üretim önbelleğini kontrol edin.'],
        'Next.js' => ['nodejs', ['package.json'], ['.next'], 'Standart üretim sunucusu için derlemeyi ve dinleme portunu kontrol edin. Statik dışa aktarımda out dizinini kullanın.'],
        'Nuxt' => ['nodejs', ['package.json'], ['.output'], 'Üretim çıktısını ve Supervisor başlangıç ayarını kontrol edin.'],
        'Django' => ['python', ['manage.py'], [], 'WSGI veya ASGI sürecini, izin verilen alan adlarını ve statik dosya dağıtımını kontrol edin.'],
    ];

    public static function supported(): array
    {
        return array_keys(self::PROFILES);
    }

    public function __construct(private readonly Files $files)
    {
    }

    public function report(Domain $site, ?array $web = null): string
    {
        $base = dirname(FileChanges::path($site, 'index.html', $web));
        $lines = ['Uygulama incelemesi · '.($web['type'] ?? $site->type()).' · '.$base];
        $found = [];
        $failed = false;
        foreach (($web ? [$base] : array_unique([$base, dirname($base), 'htdocs'])) as $dir) {
            if ($dir === '.') {
                continue;
            }
            try {
                $names = [];
                foreach ($this->files->list($site, $dir, true) as $entry) {
                    if (!$entry['isSymlink'] && ($entry['isFile'] || $entry['isDirectory'])) {
                        $names[] = $entry['name'];
                    }
                }
            } catch (\Throwable) {
                $failed = true;
                $lines[] = 'İncelenemedi · '.$dir.' için dizin erişimini kontrol edin.';
                continue;
            }
            if ($dir === $base) {
                $sensitive = array_intersect(['.env', '.git', 'auth.json', 'composer.json', 'manage.py', 'artisan'], $names);
                if ($sensitive) {
                    $lines[] = 'Öncelikli kontrol · Yayın dizininde '.implode(', ', $sensitive).' var. Web erişim kurallarını kontrol edin. Dışarıdan erişim sınanmadı.';
                }
                if (in_array($site->type(), ['php', 'static'], true) && !array_intersect(['index.html', 'index.htm', 'index.php'], $names)) {
                    $lines[] = 'Standart giriş dosyası bulunamadı. Yayın kökünü ve yönlendirme kurallarını kontrol edin.';
                }
            }
            foreach (self::PROFILES as $name => [$type, $markers, $expected, $advice]) {
                if (isset($found[$name]) || array_diff($markers, $names)) {
                    continue;
                }
                if ($type === 'nodejs') {
                    $config = $name === 'Nuxt' ? 'nuxt' : 'next';
                    if (!array_intersect([$expected[0], $config.'.config.js', $config.'.config.ts', $config.'.config.mjs'], $names)) {
                        continue;
                    }
                }
                $found[$name] = true;
                $lines[] = "\n".$name.' olası · '.$dir.' · '.implode(', ', $markers);
                if (($web['runtime'] ?? $site->type()) !== $type) {
                    $lines[] = 'Site türü farklı. '.$type.' çalışma ortamı gerekip gerekmediğini kontrol edin.';
                }
                if ($missing = array_diff($expected, $names)) {
                    $lines[] = 'Bu dizinde görülmedi · '.implode(', ', $missing);
                }
                $lines[] = $advice;
            }
        }
        if (!$found) {
            $lines[] = $failed ? 'Tanı eksik kaldı.' : 'Bilinen bir uygulama imzası bulunamadı. Özel kurulumlarda proje dizinini kontrol edin.';
        }

        return implode("\n", $lines);
    }
}
