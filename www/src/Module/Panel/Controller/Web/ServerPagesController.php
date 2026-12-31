<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Panel\Service\ReleaseState;
use App\Module\Monitoring\Entity\InstanceDiskUsage;
use App\Module\Monitoring\Service\NetworkTraffic;
use App\Module\Monitoring\Service\SpeedTest;
use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Panel\Entity\Config;
use App\Module\Panel\Service\ModuleDirectory;
use App\Module\Panel\Service\Optimize;
use App\Module\Panel\Service\PackageCatalog;
use App\Module\Panel\Service\RuntimeVersion;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ServerPagesController extends AbstractController
{
    public function __construct(
        private readonly SystemInfo $system,
        private readonly CommandExecutor $commands,
        private readonly EntityManagerInterface $em,
        private readonly SpeedTest $speed,
    ) {
    }

    public function optimize(Request $request, Optimize $optimize, string $target): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        if (!$this->isCsrfTokenValid($request->getBaseUrl().$request->getPathInfo(), $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->addFlash('success', $optimize->run($target));
        } catch (\RuntimeException) {
            $this->addFlash('danger', $target === 'disk'
                ? 'TRIM tamamlanamadı. Kök diskin TRIM desteğini ve yetkileri kontrol edin.'
                : 'Sunucu optimizasyonu tamamlanamadı. Nginx yapılandırmasını ve yetkileri kontrol edin.');
        }

        return $this->redirectToRoute('panelix_server');
    }

    public function overview(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
            if (!$this->isCsrfTokenValid('server-upgrade', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $job = new \Symfony\Component\Process\Process(['/usr/bin/sudo', '-n', '/usr/local/sbin/panelix-upgrade']);
            $job->run();
            if ($job->isSuccessful()) {
                $this->addFlash('success', 'Paket güncellemesi başlatıldı. İşlem kaydı: journalctl -u panelix-apt-upgrade');
            } else {
                $this->addFlash('danger', 'Güncelleme başlatılamadı. Çalışan bir güncelleme olup olmadığını kontrol edin.');
            }

            return $this->redirectToRoute('panelix_server');
        }
        $info = $this->system->systemInformation();
        $services = $this->system->servicesStatus();

        $running = 0;
        $stopped = 0;

        foreach ($services as $service) {
            if (($service['status'] ?? '') === 'active') {
                $running++;
            } else {
                $stopped++;
            }
        }

        $latestAppVersion = $this->latestAppVersion();
        $appVersion = (string) $this->getParameter('app_version');

        return $this->render('web/Panel/server.html.twig', [
            'info' => $info,
            'services' => $services,
            'serviceRunning' => $running,
            'serviceStopped' => $stopped,
            'disks' => $this->latestDisks(),
            'network' => $this->latestNetwork(),
            'speedTest' => $this->speed->latest(),
            'updates' => $this->system->updates(),
            'latestAppVersion' => $latestAppVersion,
            'releaseStatus' => ReleaseState::current(),
            'appUpdateAvailable' => $latestAppVersion !== null
                && $appVersion !== ''
                && version_compare($latestAppVersion, $appVersion, '>'),
        ]);
    }

    public function runtimes(Request $request, RuntimeVersion $versions, ModuleDirectory $directory, PackageCatalog $catalog): Response
    {
        $type = $request->query->getString('type', 'php');
        if (!isset(RuntimeVersion::TARGETS[$type])) {
            throw $this->createNotFoundException();
        }
        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            if (!$this->isCsrfTokenValid('default-runtime-'.$type, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $versions->setDefault($type, $request->request->getString('version'));
            $this->addFlash('success', 'Yeni siteler için varsayılan sürüm değiştirildi.');

            return $this->redirectToRoute('panelix_runtimes', ['type' => $type]);
        }
        if ($request->query->get('view') === 'details') {
            return $this->render('web/Panel/runtime-list.html.twig', ['runtimes' => $versions->details()]);
        }

        $installed = $versions->installed($type);
        $default = $versions->preferred($type, $installed);
        $sites = array_filter($directory->sites(), static fn ($site) => $site['type'] === $type);
        $counts = array_fill_keys($installed, 0);
        foreach ($sites as $site) {
            $version = $type === 'go' ? $default : $site[$type.'Version'];
            if ($version !== null && $version !== '') {
                $counts[$version] = ($counts[$version] ?? 0) + 1;
            }
        }
        $packages = array_filter($catalog->packages(), static fn (array $row): bool => $type === 'php'
            ? (bool) preg_match('/^php\d+\.\d+-fpm$/D', $row['package'])
            : $row['package'] === RuntimeVersion::TARGETS[$type][1]);

        return $this->render('web/Panel/runtimes.html.twig', [
            'management' => 'Algılanan tüm sürümler',
            'types' => RuntimeVersion::TARGETS, 'type' => $type,
            'installed' => $installed, 'defaultVersion' => $default,
            'sites' => $sites, 'counts' => $counts, 'packages' => $packages,
        ]);
    }

    public function processes(Request $request, ModuleDirectory $directory): Response
    {
        if ($request->query->get('view') === 'system') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Sistem kaynakları',
                'description' => 'Ayrıntıları görmek için bir kayıt seçin.',
                'links' => [
                    'panelix_monitoring' => ['CPU, RAM ve disk', 'Kaynak tüketimi'],
                    'panelix_processes' => ['Süreçler', 'Worker durumu'],
                ],
            ]);
        }
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Arka Plan Süreçleri',
                'description' => 'İşlem yapmak istediğiniz siteyi seçin.',
                'management' => 'Sunucu süreçleri',
                'target' => 'panelix_domain_supervisor',
                'sites' => $directory->sites(true),
            ]);
        }

        $command = new Command();
        $command->setName('ProcessList');
        $command->setCommand('/usr/bin/ps --no-headers -eo pid,user,pcpu,pmem,etime,comm --sort=-pcpu');

        $rows = [];

        try {
            $this->commands->execute($command, 20);

            foreach (preg_split('/\r?\n/', trim($command->output() ?? '')) as $line) {
                if (trim($line) === '') {
                    continue;
                }

                $parts = preg_split('/\s+/', trim($line), 6);
                $rows[] = [
                    'pid' => $parts[0] ?? '',
                    'user' => $parts[1] ?? '',
                    'cpu' => $parts[2] ?? '',
                    'mem' => $parts[3] ?? '',
                    'elapsed' => $parts[4] ?? '',
                    'name' => $parts[5] ?? '',
                ];
            }
        } catch (\Exception) {
            // Komut yoksa/çalışmazsa boş liste + uyarı durumu şablonda gösterilir
        }

        return $this->render('web/Panel/processes.html.twig', [
            'processes' => array_slice($rows, 0, 100),
            'error' => $rows === [],
        ]);
    }

    /**
     * Disk toplayıcısının son ölçümü — dosya sistemi başına en güncel satır.
     *
     * @return list<array{fileSystem: string, used: int, total: int, percent: int, usedText: string, totalText: string}>
     */
    private function latestDisks(): array
    {
        $records = $this->em
            ->getRepository(InstanceDiskUsage::class)
            ->findBy([], ['createdAt' => 'DESC'], 60);

        $disks = [];
        $seen = [];

        foreach ($records as $record) {
            $fileSystem = (string) $record->fileSystem();

            if ($fileSystem === '' || isset($seen[$fileSystem])) {
                continue;
            }

            $seen[$fileSystem] = true;

            $used = (int) $record->usedBytes();
            $total = $used + (int) $record->availableBytes();

            if ($total <= 0) {
                continue;
            }

            $disks[] = [
                'fileSystem' => $fileSystem,
                'used' => $used,
                'total' => $total,
                'percent' => (int) round($used * 100 / $total),
                'usedText' => $this->formatBytes($used),
                'totalText' => $this->formatBytes($total),
            ];
        }

        return $disks;
    }

    /**
     * @return array{rxText: string, txText: string, rxShare: float|int, txShare: float|int, monthText: string}
     */
    private function latestNetwork(): array
    {
        $db = $this->em->getConnection();
        $daily = NetworkTraffic::totals($db, new \DateTimeImmutable('today'));
        $monthly = NetworkTraffic::totals($db, new \DateTimeImmutable('first day of this month midnight'));
        $total = $daily ? array_sum($daily) : 0;

        return [
            'rxText' => $daily ? $this->formatBytes($daily['rx']) : '—',
            'txText' => $daily ? $this->formatBytes($daily['tx']) : '—',
            'rxShare' => $total ? round(100 * $daily['rx'] / $total) : 0,
            'txShare' => $total ? round(100 * $daily['tx'] / $total) : 0,
            'monthText' => $monthly ? $this->formatBytes(array_sum($monthly)) : '—',
        ];
    }

    private function latestAppVersion(): ?string
    {
        $latest = $this->em->getRepository(Config::class)->findOneBy(['configKey' => 'latest_app_version']);

        return $latest?->configValue();
    }

    private function formatBytes(int $bytes): string
    {
        foreach (['TB' => 4, 'GB' => 3, 'MB' => 2, 'KB' => 1] as $unit => $power) {
            $scale = 1024 ** $power;
            if ($bytes >= $scale) {
                return round($bytes / $scale, 1).' '.$unit;
            }
        }

        return $bytes.' B';
    }
}
