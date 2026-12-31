<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Web;

use App\Module\AiAssistant\Action\Operations;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Entity\Subdomain;

final class WebTarget
{
    public const CHILD_TOOLS = ['check', 'apps', 'overview', 'ssl', 'settings', 'files'];
    private const FILES = ['file', 'page', 'folder', ...Operations::SNAPSHOT];

    /** @return array<string, Subdomain> */
    public static function children(array $sites): array
    {
        $children = [];
        foreach ($sites as $site) {
            foreach ($site->subdomains() as $child) {
                if ($child->domain() === $site && str_ends_with($child->host(), '.'.$site->getDomainName())) {
                    $children['sub:'.$child->uuid()] = $child;
                }
            }
        }

        return $children;
    }

    public static function requested(array $sites, string $question, string $selected): ?Subdomain
    {
        $children = self::children($sites);
        $target = $children[$selected] ?? null;
        if (str_starts_with($selected, 'sub:') && !$target) {
            throw new \DomainException('Seçilen alt alana erişilemiyor.');
        }
        $mentions = static fn ($host) => preg_match('~(?<![\w.-])'.preg_quote($host, '~').'(?![\w-]|\.[\w-])~iu', $question);
        foreach ($children as $id => $child) {
            if ($mentions($child->host())) {
                if (($selected && $selected !== $id) || ($target && $target !== $child)) {
                    throw new \DomainException('Seçili hedef ve mesajdaki alan adı farklı. Tek bir alan seçin.');
                }
                $target = $child;
            }
        }
        if ($target) {
            foreach ($sites as $site) {
                if ($mentions($site->getDomainName())) {
                    throw new \DomainException('Ana alan ve alt alan için ayrı işlem isteyin.');
                }
            }
        }

        return $target;
    }

    public static function allowsChild(array $steps): bool
    {
        return $steps && !array_diff(array_column($steps, 'op'), self::FILES);
    }

    public static function forPreview(array $plan, string $target, array $sites): array
    {
        if ($plan['target'] !== 'site' || $plan['bound'] || isset($plan['confirmedTarget'])
            || !self::allowsChild($plan['steps'])) {
            throw new \DomainException('Bu planın hedefi değiştirilemez.');
        }
        if (!isset(self::children($sites)[$target])) {
            throw new \DomainException('Alt alan bulunamadı.');
        }
        $plan['web'] = self::bind($plan['steps'], '', $sites, $target);
        $plan['bound'] = $target;
        $plan['previewRequired'] = true;

        return $plan;
    }

    // Bind only hostnames supplied by the user. Never use a provider path as a document root.
    public static function bind(array &$steps, string $question, array $sites, string &$selected): ?array
    {
        $ops = array_column($steps, 'op');
        $files = self::FILES;
        $requested = self::requested($sites, $question, $selected);
        if ($requested) {
            if (!array_intersect($ops, $files)) {
                throw new \DomainException('Bu işlem alt alan için desteklenmiyor. Ana siteye uygulanmadı.');
            }
            $selected = $requested->domain()->uuid();
            $question .= ' '.$requested->host();
        }
        $standalone = $ops === ['subdomain'];
        if (!$standalone && !array_intersect($ops, $files)) {
            return null;
        }
        preg_match_all('~(?<![\w.-])(?:[a-z0-9-]+\.)+[a-z]{2,63}(?![\w-])~i', strtolower($question), $matches);
        $hosts = array_unique(preg_grep('~\.(html?|css|txt|md|json|php|js|py|svg|png|jpg)$~', $matches[0], PREG_GREP_INVERT));
        if (count($hosts) > 1) {
            throw new \DomainException('Dosya işlemi için tek bir alan adı belirtin.');
        }
        $host = reset($hosts);
        $creating = in_array('subdomain', $ops, true);
        if (!$host) {
            if ($creating && !$standalone) {
                throw new \DomainException('Sayfayı eklemek için alt alan adını tam olarak yazın.');
            }
            return null;
        }
        $parent = null;
        foreach ($sites as $site) {
            $domain = strtolower($site->getDomainName());
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                if (!$parent || strlen($domain) > strlen($parent->getDomainName())) {
                    $parent = $site;
                }
            }
        }
        if (!$parent) {
            if (($ops[0] ?? '') === 'site' && strtolower($steps[0]['name'] ?? '') === $host) {
                return null;
            }
            throw new \DomainException('Bu hedefe erişilemiyor. Panelix’te kayıtlı bir site veya ona bağlı alt alan adı yazın.');
        }
        if ($selected && $selected !== $parent->uuid()) {
            throw new \DomainException('Seçili site ile istekteki hedef farklı.');
        }
        $selected = $parent->uuid();
        $domain = strtolower($parent->getDomainName());
        $label = substr($host, 0, -strlen('.'.$domain));
        if ($standalone) {
            if ($host !== $domain) {
                if (!in_array(strtolower($steps[0]['name'] ?? ''), [$label, $host], true)) {
                    throw new \DomainException('Önerilen alt alan adı istekteki adresle eşleşmiyor.');
                }
                $steps[0]['name'] = $label;
            }
            return null;
        }
        if ($creating && $host === $domain) {
            throw new \DomainException('Alt alan ve dosya işlemi için alt alanın tam adresini yazın.');
        }
        if (in_array($ops[0], ['site', 'subdomain'], true)) {
            if (count($steps) < 2 || array_diff(array_slice($ops, 1), $files)
                || !in_array(strtolower($steps[0]['name'] ?? ''), [$host, $label], true)
                || !in_array($steps[0]['type'] ?? '', ['', 'static'], true)) {
                throw new \DomainException('Site ve dosya hedeflerini ayrı isteklerde belirtin.');
            }
            array_shift($steps);
        }
        if (array_intersect(array_column($steps, 'op'), ['site', 'subdomain'])) {
            throw new \DomainException('Tek bir yayın hedefi seçin.');
        }
        if ($host === $domain) {
            return null;
        }
        if (array_diff(array_column($steps, 'op'), $files)) {
            throw new \DomainException('Alt alan dosyalarını ve ana site işlemlerini ayrı ayrı isteyin.');
        }
        if (strlen($host) > 128 || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \DomainException('Alt alan adı geçerli değil.');
        }
        $child = self::child($parent, $host);
        if (!$child) {
            if (str_contains($label, '.') || array_intersect(array_column($steps, 'op'), Operations::SNAPSHOT)
                || (!$creating && !in_array('page', $ops, true))) {
                throw new \DomainException('Alt alan adı bulunamadı. Önce Panelix’te ekleyin.');
            }
            array_unshift($steps, ['op' => 'subdomain', 'name' => $label]);
        }

        return ['host' => $host, 'id' => $child?->uuid(), 'root' => (string) $child?->root()];
    }

    public static function child(Domain $site, string $host): ?Subdomain
    {
        foreach ($site->subdomains() as $child) {
            if ($child->host() === $host) {
                if (!$child->active() || $child->domain() !== $site
                    || !in_array($child->type(), [Subdomain::TYPE_STATIC, Subdomain::TYPE_APPLICATION], true)) {
                    throw new \DomainException('Alt alan etkin bir web dizini kullanmıyor. Durumunu ve yayın türünü kontrol edin.');
                }
                return $child;
            }
        }
        return null;
    }
}
