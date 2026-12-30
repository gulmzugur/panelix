<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Action;

use App\Module\AiAssistant\Capability\Diagnostics\SiteReview;
use App\Module\AiAssistant\Capability\Web\FileChanges;
use App\Module\Database\Entity\Database;
use App\Module\Mail\Service\MailValidator;
use Symfony\Component\Uid\Uuid;

final class Operations
{
    public const SERVER = ['service', 'account', 'firewall', 'docker'];
    public const ROOT = [...self::SERVER, 'dns', 'deleteSite'];
    public const SNAPSHOT = ['read', 'edit', 'move', 'deleteFile'];
    public const LABELS = [
        'setting' => 'Site ayarı',
        'read' => 'Dosyayı yerel göster', 'edit' => 'Dosyayı düzenle', 'move' => 'Dosyayı taşı',
        'deleteFile' => 'Dosyayı yedekle ve sil', 'code' => 'Kaynak taslağı oluştur (~/assistant-drafts)',
        'restore' => 'Güvenlik yedeği al ve geri yükle', 'deleteSite' => 'Yedekle ve siteyi sil',
        'ssl' => 'TLS sertifikası', 'dns' => 'Cloudflare DNS', 'cron' => 'Cron görevi', 'mail' => 'Posta',
        'git' => 'Git dağıtımı', 'wordpress' => 'WordPress', 'docker' => 'Docker', 'firewall' => 'Güvenlik duvarı (TCP)',
        'account' => 'Hesap', 'analyze' => 'Maskelenmiş hata kesitlerini sağlayıcıyla paylaş',
    ];

    public static function group(array $step): string
    {
        return match ($step['op']) {
            'read', 'edit', 'move', 'deleteFile', 'file', 'page', 'folder' => 'files',
            'database', 'optimize' => 'database',
            'verify' => 'backup',
            'backup', 'restore', 'code', 'mail' => $step['op'],
            'cron', 'git', 'wordpress' => 'deploy',
            'analyze' => 'logs',
            'docker', 'firewall', 'service', 'account' => 'services',
            default => 'site',
        };
    }

    public static function risk(array $step): string
    {
        if (in_array($step['op'], ['read', 'file', 'page', 'folder', 'verify'], true)
            || in_array($step['type'], ['list', 'status'], true)) {
            return 'Düşük';
        }
        return in_array($step['op'], ['site', 'subdomain', 'backup', 'database', 'optimize', 'code', 'ssl'], true) ? 'Orta' : 'Yüksek';
    }

    public static function normalize(mixed $input): array
    {
        if (!is_array($input)) {
            throw new \DomainException('Geçersiz işlem.');
        }
        $step = [];
        foreach (['op', 'name', 'type', 'title', 'text'] as $key) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || str_contains($value, "\0")) {
                throw new \DomainException('Geçersiz işlem parametresi.');
            }
            $step[$key] = $value;
        }
        ['op' => $op, 'name' => $name, 'type' => $type, 'text' => $text] = $step;
        if (isset(self::LABELS[$op])) {
            return self::validate($step);
        }
        $valid = match ($op) {
            'site' => in_array($type, ['static', 'php', 'nodejs', 'go', 'python'], true)
                && (in_array($type, ['static', 'php'], true) || (ctype_digit($text) && (int)$text >= 1024 && (int)$text <= 65535)) && strlen($name) <= 128
                && preg_match('/\.[a-z]{2,63}$/iD', $name) && filter_var($name, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME),
            'page', 'file', 'folder' => strlen($name) < 180
                && preg_match('#^(?:[a-zA-Z0-9_-]+/){0,5}[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9]+)?$#D', $name)
                && match ($op) {
                    'page' => str_ends_with($name, '.html'),
                    'folder' => !str_contains($name, '.'),
                    'file' => preg_match('/\.(txt|md|json)$/D', $name)
                        && (!str_ends_with($name, '.json') || (json_decode($text, true) !== null || json_last_error() === JSON_ERROR_NONE)),
                },
            'verify' => $name === 'latest',
            'backup' => $name === 'site',
            'optimize' => preg_match(Database::PATTERN, $name),
            'database' => preg_match(Database::PATTERN, $name) && in_array($type, ['mysql', 'mariadb', 'postgresql', 'mongodb'], true),
            'subdomain' => preg_match('/^[a-z0-9][a-z0-9-]{0,61}[a-z0-9]$|^[a-z0-9]$/D', $name),
            'service' => preg_match('/^[a-z0-9.-]{1,64}$/D', $name) && in_array($type, ['start', 'stop', 'restart', 'reload'], true),
            default => false,
        };
        if (!$valid || mb_strlen($step['title']) > 120 || strlen($text) > 8192) {
            throw new \DomainException(match (true) {
                mb_strlen($step['title']) > 120 => 'Sayfa başlığını en fazla 120 karakterle sınırlandırın.',
                strlen($text) > 8192 => 'İçerik 8 KiB sınırını aşıyor. Daha kısa bir metin deneyin.',
                $op === 'page' => 'Sayfa için index.html gibi yayın dizinine göre bir dosya adı belirtin.',
                $op === 'subdomain' => 'Alt alan için tek bir etiket belirtin. Örneğin blog.example.org için blog yazın.',
                $op === 'file' => 'Yeni dosya için TXT, MD veya geçerli JSON kullanın. HTML için sayfa oluşturmayı isteyin.',
                default => 'Plan desteklenmeyen bir işlem veya geçersiz bir hedef içeriyor. İşlemi ve hedefi ayrı ayrı belirtin.',
            });
        }
        if (!in_array($op, ['site', 'service', 'database'], true) && !($op === 'page' && $type === 'art')) {
            $step['type'] = '';
        }
        if (!in_array($op, ['file', 'page'], true) && !($op === 'site' && in_array($type, ['nodejs', 'python', 'go'], true))) {
            $step['text'] = '';
        }
        if ($op !== 'page') {
            $step['title'] = '';
        }

        return $step;
    }

    public static function validate(array $step): array
    {
        ['op' => $op, 'type' => $type, 'name' => $name, 'title' => $title, 'text' => $text] = $step;
        $isId = Uuid::isValid($name);
        $schedule = preg_match('~^[0-9*,/-]+(?: [0-9*,/-]+){4}$~D', $title);
        $valid = match ($op) {
            'setting' => isset(SiteReview::CHANGES[$name]) && in_array($type, ['on', 'off'], true),
            'read', 'edit', 'deleteFile' => FileChanges::valid($name),
            'move' => FileChanges::valid($name) && FileChanges::valid($type) && $name !== $type
                && pathinfo($name, PATHINFO_EXTENSION) === pathinfo($type, PATHINFO_EXTENSION),
            'code' => preg_match('~^[\w-]+\.(php|js|py|go|html|css)$~D', $name) && $text !== '',
            'restore' => preg_match('~^[a-zA-Z0-9_.-]+\.tar\.gz$~D', $name)
                && ($type === 'files' || ($type === 'database' && preg_match(Database::PATTERN, $text))),
            'deleteSite' => filter_var($name, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME),
            'ssl' => in_array($type, ['issue', 'renew'], true),
            'dns' => $type === 'list' || (preg_match('~^(?:@|[a-z0-9_-]{1,63})$~D', $name)
                && ($title === '' || preg_match('/^[a-f0-9]{32}$/D', $title))
                && ($type === 'delete' ? $title !== '' : in_array($type, ['A', 'AAAA', 'CNAME', 'TXT', 'MX'], true) && $text !== '')),
            'cron' => $type === 'list' || ($type === 'delete' && $isId) ||
                ($schedule && ($type === 'create' || ($type === 'update' && $isId))
                && (($type === 'update' && $text === '') || preg_match('~^(?:[\w-]+/){0,5}[\w-]+\.php$~D', $text))),
            'mail' => MailValidator::validLocalPart($name) && $name === strtolower($name)
                && (in_array($type, ['create', 'quota'], true) ? ctype_digit($text) && (int)$text >= 1 && (int)$text <= 1048576
                    : in_array($type, ['forward', 'unforward'], true) && MailValidator::validEmail($text)),
            'git' => in_array($type, ['connect', 'deploy'], true) && preg_match('~^https://git(?:hub|lab)\.com/[\w-]+/[\w.-]+$~D', $name)
                && !str_contains($name.$text, '..') && ($text === '' || preg_match('~^[\w][\w./-]{0,63}$~D', $text)),
            'wordpress' => in_array($type, ['status', 'update'], true) || ($type === 'install'
                && preg_match('/^[A-Za-z0-9_]{3,48}$/D', $name) && filter_var($text, FILTER_VALIDATE_EMAIL)),
            'docker' => $type === 'list' || (in_array($type, ['start', 'stop', 'restart'], true) && preg_match('/^[\w][\w.-]{0,127}$/D', $name)),
            'firewall' => $type === 'list' || (in_array($type, ['allow', 'remove'], true) && ctype_digit($name) && (int)$name >= 1
                && (int)$name <= 65535 && filter_var($text, FILTER_VALIDATE_IP)),
            'account' => preg_match('/^[\pL\pN][\pL\pN ._-]{0,47}$/uD', $name)
                && ($type === 'create' ? filter_var($text, FILTER_VALIDATE_EMAIL) : $type === 'limit' && ctype_digit($text) && (int)$text > 0 && (int)$text <= 1000000),
            'analyze' => $name === 'logs',
            default => false,
        };
        if (!$valid || strlen($name)>255 || strlen($type)>180 || strlen($title)>512 || strlen($text)>16384
            || preg_match('/[\x00-\x1f\x7f]/', $name.$type) || preg_match('/[\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', $name.$type.$title.$text)) {
            throw new \DomainException('Geçersiz işlem veya parametre.');
        }
        // Discard unused fields so an unrelated model parameter cannot lower the risk classification.
        if (in_array($op, ['read', 'edit', 'deleteFile', 'code', 'deleteSite', 'analyze'], true)) {
            $step['type'] = '';
        }
        if (!in_array($op, ['cron', 'dns', 'edit'], true)) {
            $step['title'] = '';
        }
        if (in_array($op, ['deleteSite', 'analyze', 'ssl', 'read', 'deleteFile', 'move', 'setting', 'docker'], true)
            || $step['type'] === 'list' || ($op === 'restore' && $type === 'files')
            || ($op === 'cron' && $type === 'delete') || ($op === 'git' && $type === 'deploy')) {
            $step['text'] = '';
        }
        if ($step['type'] === 'list') {
            $step['name'] = $op;
            $step['title'] = '';
        }
        return $step;
    }
}
