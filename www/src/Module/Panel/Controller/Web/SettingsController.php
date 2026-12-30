<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\AiAssistant\Security\Ledger;
use App\Module\Backup\Entity\BackupTarget;
use App\Module\Panel\Service\Notifier;
use App\Module\Panel\Service\PanelAddress;
use App\Module\Panel\Service\Settings;
use App\Module\Panel\Service\Tokens;
use App\Shared\Security\PanelAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class SettingsController extends AbstractController
{
    public const TIMEZONES = [
        'Europe/Istanbul' => 'Europe/Istanbul (UTC+3)',
        'UTC' => 'UTC',
        'Europe/Berlin' => 'Europe/Berlin',
        'Europe/London' => 'Europe/London',
        'America/New_York' => 'America/New_York',
    ];

    public function __construct(private readonly Settings $settings)
    {
    }

    public function index(Tokens $tokens, PanelAddress $address, EntityManagerInterface $em): Response
    {
        $config = $this->settings->values([
            'panel_name', 'panel_timezone', 'panel_language', 'latest_app_version', PanelAccess::KEY,
            ...array_keys(Notifier::DEFAULTS),
        ]);
        $latest = $config['latest_app_version'] ?? null;
        $current = (string) $this->getParameter('app_version');

        return $this->render('web/Panel/settings.html.twig', [
            'address' => $address->active(),
            'terminalAccounts' => $this->isGranted('ROLE_SUPER_ADMIN') ? $em->getRepository(\App\Module\Account\Entity\Account::class)->findBy([], ['name' => 'ASC']) : [],
            'aiGroups' => Ledger::GROUPS, 'aiLimits' => Ledger::LIMITS,
            'aiRules' => json_decode($this->settings->get('assistant_rules') ?? '{}', true),
            'assistantPolicy' => json_decode($this->settings->get('assistant_access') ?? '[]', true) ?: [],
            'terminalPolicy' => json_decode($this->settings->get('terminal_access') ?? '[]', true) ?: [],
            'panelUser' => $this->getUser(),
            'panelName' => $config['panel_name'] ?? 'Panelix',
            'timezone' => $config['panel_timezone'] ?? 'Europe/Istanbul',
            'language' => $config['panel_language'] ?? 'tr',
            'timezones' => self::TIMEZONES,
            'currentVersion' => $current,
            'latestVersion' => $latest,
            'releaseHash' => $this->settings->get('release_sha256'),
            'releaseStatus' => trim((string) @file_get_contents('/var/lib/panelix-update/status')),
            'updateAvailable' => $current !== '' && $latest !== null && $latest !== '' && version_compare($latest, $current, '>'),
            'tokens' => $tokens->forUser($this->getUser()),
            'backupTargets' => $em->getRepository(BackupTarget::class)->findBy([], ['name' => 'ASC']),
            'notify' => Notifier::preferences($config),
            'access' => PanelAccess::decode($config[PanelAccess::KEY] ?? null),
            'periods' => PanelAccess::PERIODS,
        ]);
    }

    #[IsCsrfTokenValid('panelix_settings_save', tokenKey: '_csrf_token', methods: ['POST'])]
    public function save(Request $request, PanelAddress $address): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->redirectToRoute('panelix_settings');
        }

        if ($request->request->has('assistantSection')) {
            $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
            $ids = array_values(array_unique(array_filter($request->request->all('allow'), static fn ($id) =>
                is_string($id) && \Symfony\Component\Uid\Uuid::isValid($id))));
            if (!$request->request->has('rulesComplete')) {
                throw $this->createAccessDeniedException();
            }
            $rules = [];
            foreach ($request->request->all('rules') as $uuid => $input) {
                if (is_array($input) && \Symfony\Component\Uid\Uuid::isValid((string) $uuid)) {
                    $groups = array_values(array_intersect(array_keys(Ledger::GROUPS), $input['groups'] ?? []));
                    $rules[$uuid] = compact('groups') + Ledger::limits($input);
                }
            }
            $this->settings->save([
                'assistant_access' => json_encode($ids, JSON_THROW_ON_ERROR),
                'assistant_rules' => json_encode($rules, JSON_THROW_ON_ERROR),
            ]);
            $this->addFlash('success', 'AiAssistant izinleri kaydedildi.');

            return $this->redirectToRoute('panelix_settings', ['tab' => 'security', '_fragment' => 'assistant-access']);
        }

        if ($request->request->has('terminalSection')) {
            $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
            $ids = array_values(array_unique(array_filter($request->request->all('allow'), static fn ($id) =>
                is_string($id) && preg_match('/^(account|site):[a-f0-9-]{36}$/D', $id))));
            $this->settings->save(['terminal_access' => json_encode($ids, JSON_THROW_ON_ERROR)]);
            $this->addFlash('success', 'Yeni oturumlar için terminal izinleri kaydedildi.');

            return $this->redirectToRoute('panelix_settings', ['tab' => 'security', '_fragment' => 'terminal-access']);
        }
        $changes = [];
        $notifications = $request->request->has('notifySection');
        $security = $request->request->has('securitySection');
        if ($security) {
            try {
                $policy = PanelAccess::fromRequest($request);
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('panelix_settings', ['tab' => 'security']);
            }
            $changes[PanelAccess::KEY] = json_encode($policy, JSON_THROW_ON_ERROR);
        } elseif ($notifications) {
            foreach (array_keys(Notifier::DEFAULTS) as $key) {
                $changes[$key] = $request->request->getBoolean($key) ? '1' : '0';
            }
        } else {
            $name = trim($request->request->getString('panelName'));
            $timezone = $request->request->getString('panelTimezone');
            $language = $request->request->getString('panelLanguage');
            if ($name === '' || mb_strlen($name) > 64 || !isset(self::TIMEZONES[$timezone]) || !in_array($language, ['tr', 'en'], true)) {
                $this->addFlash('error', 'Panel adı, saat dilimi veya dil seçimi geçersiz.');

                return $this->redirectToRoute('panelix_settings');
            }

            $active = $address->active();
            $host = strtolower(trim($request->request->getString('fqdn', $active['host'] ?? $request->getHost())));
            $port = $request->request->getInt('port', $active['port'] ?? $request->getPort());
            if ($host !== ($active['host'] ?? $request->getHost()) || $port !== ($active['port'] ?? $request->getPort())) {
                $this->denyAccessUnlessGranted('ROLE_ADMIN');
                try {
                    $address->apply($host, $port);
                } catch (\Throwable) {
                    $this->addFlash('danger', 'Panel adresi uygulanamadı. Alan adını, portu ve NGINX hizmetini kontrol edin.');

                    return $this->redirectToRoute('panelix_settings');
                }
                $this->addFlash('info', 'Panel adresi değişti. DNS, TLS ve port erişimini kontrol edin. 8443 açık kalır.');
            }
            $changes['panel_name'] = $name;
            $changes['panel_timezone'] = $timezone;
            $changes['panel_language'] = $language;
        }

        $this->settings->save($changes);
        $this->addFlash('success', 'Ayarlar kaydedildi');

        return $this->redirectToRoute('panelix_settings', $security ? ['tab' => 'security'] : ($notifications ? ['tab' => 'notifications'] : []));
    }

    /**
     * Sürüm taraması (POST): latest_app_version config'iyle karşılaştırır.
     */
    #[IsCsrfTokenValid('panelix_settings_version_check', tokenKey: '_csrf_token', methods: ['POST'])]
    public function checkVersion(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->redirectToRoute('panelix_settings');
        }

        $current = (string) $this->getParameter('app_version');
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        require_once dirname(__DIR__, 6).'/scripts/release/feed.php';
        try {
            $release = \PanelixFeed::latest();
            $latest = $release['version'];
            $this->settings->save(['latest_app_version' => $latest, 'release_sha256' => $release['sha256']]);
        } catch (\Throwable) {
            $this->settings->save(['latest_app_version' => null, 'release_sha256' => null]);
            $this->addFlash('warning', 'İmzalı sürüm bilgisi alınamadı. Yayın kaynağını kontrol edin.');
            return $this->redirectToRoute('panelix_settings', ['_fragment' => 'updates']);
        }

        if (!$current || !$latest) {
            $this->addFlash('warning', 'Kurulu sürüm veya güncel sürüm bilgisi alınamadı.');
        } elseif (version_compare($latest, $current, '>')) {
            $this->addFlash('warning', sprintf('Yeni sürüm var: v%s → v%s', $current, $latest));
        } else {
            $this->addFlash('success', 'En güncel sürümdesiniz (v' . $current . ')');
        }

        return $this->redirectToRoute('panelix_settings');
    }
}
