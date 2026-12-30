<?php

declare(strict_types=1);

namespace App\Shared\Menu;

use App\Module\Account\Entity\AccountUser;
use App\Module\Panel\Entity\User;
use App\Shared\Security\AccountPolicy;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Kanonik sidebar menü üretimi.
 *
 * Ağaç birebir kanonik sözleşmeden üretilir; rol gruplarına göre filtrelenir.
 * Menü verisi yalnızca gezinme kolaylığıdır — gerçek yetki kontrolü her
 * route'ta AccountAccessSubscriber'dadır.
 */
final class Builder
{
    public function __construct(
        private readonly TokenStorageInterface $tokens,
        private readonly TranslatorInterface $translator,
        private readonly RequestStack $requests,
        private readonly UrlGeneratorInterface $urls,
        private readonly AccountPolicy $policy,
        private readonly ?\App\Module\AiAssistant\Security\Access $assistant = null,
    ) {
    }

    /**
     * @return array{menu: array<int, array{group: string, items: array<int, array{icon: string, title: string, children?: list<string>}>}>, href: array<string, string>}
     */
    public function menu(): array
    {
        $token = $this->tokens->getToken();
        $user = $token?->getUser();

        if ($user instanceof AccountUser) {
            return $this->account($user);
        }

        // Hiyerarşi token'a işlenmez — ADMIN ve SUPER_ADMIN'i tek tek ara
        // (AccountAccessSubscriber ile aynı desen)
        $roles = $token?->getRoleNames() ?? [];

        if ($user instanceof User && (in_array(User::ROLE_ADMIN, $roles, true) || in_array(User::ROLE_SUPER_ADMIN, $roles, true))) {
            return $this->root();
        }

        // ROLE_USER panel görüntüleyicisi + oturumsuz güvenli varsayılan
        return $this->viewer();
    }

    /**
     * Kanonik Root ağacı.
     */
    private function root(): array
    {
        return $this->build(
            [
                ['group' => 'Sunucu Yönetimi', 'items' => [
                    ['icon' => 'layout-dashboard', 'title' => 'Genel Bakış'],
                    ['icon' => 'users', 'title' => 'Hesaplar'],
                    ['icon' => 'globe', 'title' => 'Siteler ve Alan Adları'],
                ]],
                ['group' => 'Sistem', 'items' => [
                    ['icon' => 'server', 'title' => 'Sunucu', 'children' => [
                        'Sunucu Bilgileri',
                        'Kaynak Kullanımı',
                        'Servisler',
                        'Çalışma Ortamları',
                        'Arka Plan Süreçleri',
                        'Terminal',
                    ]],

                    ['icon' => 'boxes', 'title' => 'Uygulamalar', 'children' => [
                        'Git ve Yayınlama',
                        'Docker',
                        'Redis',
                        'Veritabanları',
                        'Zamanlanmış Görevler',
                        'E-posta',
                        'Paket Kataloğu',
                    ]],

                    ['icon' => 'chart', 'title' => 'İzleme', 'children' => [
                        'Trafik Analitiği',
                        'Kayıt Merkezi',
                        'Sağlık ve Olaylar',
                        'Site İzleme',
                    ]],

                    ['icon' => 'shield', 'title' => 'Güvenlik'],

                    ['icon' => 'hard-drive-download', 'title' => 'Yedekleme', 'children' => [
                        'Yedekler',
                        'Planlar',
                        'Hedefler',
                    ]],

                    ['icon' => 'activity', 'title' => 'Etkinlikler', 'children' => [
                        'Sistem Etkinliği',
                        'Hesap Etkinliği',
                        'Kullanıcı Etkinliği',
                        'Denetim Kayıtları',
                        'Operasyon Geçmişi',
                    ]],
                ]],
                ['group' => 'Yönetim', 'items' => [
                    ['icon' => 'users', 'title' => 'Kullanıcılar'],
                    ['icon' => 'bell', 'title' => 'Bildirimler'],
                    ['icon' => 'plug', 'title' => 'Entegrasyonlar'],
                    ['icon' => 'gear', 'title' => 'Ayarlar'],
                ]],
            ],
            [
                'Genel Bakış' => $this->urls->generate('panelix_dashboard'),
                'Hesaplar' => $this->urls->generate('panelix_accounts'),
                'Siteler ve Alan Adları' => $this->urls->generate('panelix_sites'),
                'Alan Adları' => $this->urls->generate('panelix_domains'),
                'Sunucu Bilgileri' => $this->urls->generate('panelix_server'),
                'Kaynak Kullanımı' => $this->urls->generate('panelix_monitoring'),
                'Servisler' => $this->urls->generate('panelix_services'),
                'Çalışma Ortamları' => $this->urls->generate('panelix_runtimes'),
                'Arka Plan Süreçleri' => $this->urls->generate('panelix_processes'),
                'Terminal' => $this->urls->generate('panelix_terminal'),
                'Git ve Yayınlama' => $this->urls->generate('panelix_deployments'),
                'Docker' => $this->urls->generate('panelix_docker'),
                'Redis' => $this->urls->generate('panelix_redis'),
                'Veritabanları' => $this->urls->generate('panelix_databases'),
                'Zamanlanmış Görevler' => $this->urls->generate('panelix_cron'),
                'E-posta' => $this->urls->generate('panelix_mail'),
                'Supervisor / Workers' => $this->urls->generate('panelix_supervisors'),
                'Paket Kataloğu' => $this->urls->generate('panelix_catalog'),
                'Trafik Analitiği' => $this->urls->generate('panelix_analytics'),
                'Sistem Metrikleri' => $this->urls->generate('panelix_metrics'),
                'Kayıt Merkezi' => $this->urls->generate('panelix_logs'),
                'Sağlık ve Olaylar' => $this->urls->generate('panelix_health'),
                'Site İzleme' => $this->urls->generate('panelix_uptime'),
                'Güvenlik' => $this->urls->generate('panelix_firewall'),
                'Fail2Ban' => $this->urls->generate('panelix_fail2ban'),
                'IP Engelleme' => $this->urls->generate('panelix_ip_blocks'),
                'Yedekler' => $this->urls->generate('panelix_backups'),
                'Planlar' => $this->urls->generate('panelix_backup_plans'),
                'Hedefler' => $this->urls->generate('panelix_backup_targets'),
                'Sistem Etkinliği' => $this->urls->generate('panelix_activity'),
                'Hesap Etkinliği' => $this->urls->generate('panelix_activity', ['target' => 'account']),
                'Kullanıcı Etkinliği' => $this->urls->generate('panelix_activity', ['actor' => 'user']),
                'Denetim Kayıtları' => $this->urls->generate('panelix_audits'),
                'Operasyon Geçmişi' => $this->urls->generate('panelix_operations'),
                'Kullanıcılar' => $this->urls->generate('panelix_users'),
                'Bildirimler' => $this->urls->generate('panelix_notifications'),
                'Entegrasyonlar' => $this->urls->generate('panelix_integrations'),
                'Ayarlar' => $this->urls->generate('panelix_settings'),
            ],
        );
    }

    /**
     * Hesap kapsamındaki gezinme bağlantılarını oluşturur.
     */
    private function account(AccountUser $user): array
    {
        $owner = $user->account();
        if (null === $owner) {
            return $this->viewer();
        }

        $params = ['account' => $owner->uuid()];
        $data = $this->build(
            [
                ['group' => 'GENEL', 'items' => [
                    ['icon' => 'home', 'title' => 'Hesap Özeti'],
                    ['icon' => 'globe', 'title' => 'Alan Adları'],
                    ['icon' => 'users', 'title' => 'Kullanıcılar ve Roller'],
                    ['icon' => 'activity', 'title' => 'Etkinlikler'],
                ]],
                ['group' => 'HESAP', 'items' => [
                    ['icon' => 'gear', 'title' => 'Ayarlar'],
                ]],
            ],
            [
                'Hesap Özeti' => $this->urls->generate('panelix_account', $params),
                'Alan Adları' => $this->urls->generate('panelix_account_sites', $params),
                'Kullanıcılar ve Roller' => $this->urls->generate('panelix_account_users', $params),
                'Etkinlikler' => $this->urls->generate('panelix_account_activity', $params),
                'Ayarlar' => $this->urls->generate('panelix_account_settings', $params),
            ],
        );
        if (!$this->policy->permits($user, 'panelix_account_settings', 'GET')) {
            unset($data['href']['Ayarlar']);
            array_pop($data['menu']);
        }

        return $data;
    }

    private function viewer(): array
    {
        return $this->build(
            [
                ['group' => 'GENEL', 'items' => [
                    ['icon' => 'home', 'title' => 'Genel Bakış'],
                ]],
            ],
            [
                'Genel Bakış' => $this->urls->generate('panelix_dashboard'),
            ],
        );
    }

    /**
     * Grup/öğe başlıklarını çevirip çıkış şekline dönüştürür.
     *
     * @param list<array{group: string, items: list<array{icon: string, title: string, children?: list<string>}>}> $groups
     * @param array<string, string> $hrefs
     * @return array{menu: list<array{group: string, items: list<array{icon: string, title: string, children?: list<string>}>}>, href: array<string, string>}
     */
    private function build(array $groups, array $hrefs): array
    {
        if ($this->assistant?->scope($this->tokens->getToken()?->getUser())) {
            $groups[0]['items'][] = ['icon' => 'message-circle', 'title' => 'AiAssistant'];
            $hrefs['AiAssistant'] = $this->urls->generate('panelix_assistant');
        }

        $menu = [];

        foreach ($groups as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                $item['title'] = $this->translate($item['title']);

                if (isset($item['children'])) {
                    $item['children'] = array_map(fn ($child) => $this->translate($child), $item['children']);
                }

                $items[] = $item;
            }

            $menu[] = ['group' => $this->translate($group['group']), 'items' => $items];
        }

        $request = $this->requests->getCurrentRequest();
        $path = $request?->getPathInfo() ?? '';
        $current = '';
        foreach ($hrefs as $label => $href) {
            if ($href === $request?->getRequestUri() || ('' === $current && $href === $request?->getBaseUrl().$path)) {
                $current = $label;
            }
        }
        if ($current === '') {
            $current = match (explode('/', trim($path, '/'))[0]) {
                'account' => $request?->attributes->get('_scope') === 'domain' ? 'Siteler ve Alan Adları' : 'Hesaplar',
                'assistant' => 'AiAssistant',
                'user' => 'Kullanıcılar',
                'redis' => 'Redis',
                'traffics' => 'Trafik Analitiği',
                'docker' => 'Docker',
                'mail' => 'E-posta',
                'operations' => 'Operasyon Geçmişi',
                'security', 'fail2ban' => 'Güvenlik',
                default => '',
            };
        }

        return ['menu' => $menu, 'href' => $hrefs, 'current' => $current];
    }

    private function translate(string $text): string
    {
        return $this->translator->trans($text);
    }
}
