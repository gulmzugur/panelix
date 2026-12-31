<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Entity\BackupTarget;
use App\Module\Monitoring\Service\AccessLogAnalyzer;
use App\Module\Monitoring\Service\SiteChecks;
use App\Module\Operation\Entity\Operation;
use App\Module\Operation\Status;
use App\Module\Panel\Service\ModuleDirectory;
use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Entity\BlockedIp;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class InsightsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccessLogAnalyzer $logs,
        private readonly CommandExecutor $commands,
    ) {
    }

    public function analytics(Request $request, ModuleDirectory $directory): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Trafik Analitiği',
                'description' => 'İşlem yapmak istediğiniz siteyi seçin.',
                'management' => 'Trafik özeti',
                'target' => 'panelix_domain_monitoring',
                'sites' => $directory->sites(),
            ]);
        }

        $content = $this->accessLog(2000);

        return $this->render('web/Panel/analytics.html.twig', [
            'summary' => $content === '' ? null : $this->logs->analyze($content),
        ]);
    }

    public function traffics(Request $request, ModuleDirectory $directory): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Trafik Analitiği',
                'description' => 'İşlem yapmak istediğiniz siteyi seçin.',
                'management' => 'Erişim kayıtları',
                'target' => 'panelix_domain_monitoring',
                'sites' => $directory->sites(),
            ]);
        }

        return $this->render('web/Panel/traffics.html.twig', [
            'lines' => $this->logs->lines($this->accessLog(300)),
        ]);
    }

    public function health(Request $request): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Sağlık ve Olaylar',
                'description' => 'Sorunları kaynağına göre inceleyin.',
                'management' => 'Sağlık raporu',
                'links' => [
                    'panelix_services' => ['NGINX', 'Servis kontrolleri'],
                    'panelix_uptime' => ['HTTP yanıtları', 'Site Erişimi'],
                    'panelix_logs' => ['Sistem olayları', 'Hata kayıtları'],
                ],
            ]);
        }

        $since = new \DateTimeImmutable('-24 hours');
        $failedOps = $this->em->createQuery(
            'SELECT o FROM '.Operation::class.' o
             WHERE o.status = :status AND o.createdAt > :since
             ORDER BY o.id DESC'
        )
            ->setParameter('status', Status::FAILED->value)
            ->setParameter('since', $since)
            ->setMaxResults(20)
            ->getResult();

        $blockedCount = (int) $this->em->createQuery(
            'SELECT COUNT(b.id) FROM '.BlockedIp::class.' b WHERE b.createdAt > :since'
        )
            ->setParameter('since', $since)
            ->getSingleScalarResult();

        return $this->render('web/Panel/health.html.twig', [
            'failedOperations' => $failedOps,
            'blockedCount' => $blockedCount,
        ]);
    }

    public function uptime(ModuleDirectory $directory, Request $request, SiteChecks $checks): Response
    {
        if (!$request->query->has('days') && $request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Site İzleme',
                'description' => 'İşlem yapmak istediğiniz siteyi seçin.',
                'management' => 'Erişim geçmişi',
                'target' => 'panelix_domain_monitoring',
                'sites' => $directory->sites(),
            ]);
        }

        $domains = $this->em->createQuery(
            'SELECT d, c, a FROM '.Domain::class.' d JOIN d.account a
             LEFT JOIN d.activeCertificate c
             ORDER BY d.domainName ASC'
        )
            ->getResult();

        $days = $request->query->getInt('days', 1);
        if (!in_array($days, [1, 7, 30], true)) {
            $days = 1;
        }

        return $this->render('web/Panel/uptime.html.twig', [
            'days' => $days, 'history' => $checks->history($days),
            'domains' => $domains,
        ]);
    }

    public function backupTargets(): Response
    {
        $plans = $this->em->createQuery(
            'SELECT t.uuid AS target, COUNT(p.id) AS amount FROM '.BackupPlan::class.' p
             LEFT JOIN p.target t GROUP BY t.uuid'
        )->getArrayResult();
        $targets = $this->em->getRepository(BackupTarget::class)->findBy([], ['name' => 'ASC']);
        $counts = [];
        $localPlans = 0;
        foreach ($plans as $plan) {
            if ($plan['target'] === null) {
                $localPlans = (int) $plan['amount'];
            } else {
                $counts[$plan['target']] = (int) $plan['amount'];
            }
        }

        // Yerel hedef disk durumu (gerçek df çıktısı)
        $disk = null;

        $command = new Command();
        $command->setName('BackupDisk');
        $command->setCommand('/bin/df -h /opt/panelix/backups/sites');

        try {
            $this->commands->execute($command, 15);

            $lines = array_values(array_filter(preg_split('/\r?\n/', trim($command->output() ?? ''))));

            if (isset($lines[1])) {
                $parts = preg_split('/\s+/', trim($lines[1]));
                $disk = [
                    'size' => $parts[1] ?? '?',
                    'used' => $parts[2] ?? '?',
                    'available' => $parts[3] ?? '?',
                    'usePercent' => $parts[4] ?? '?',
                ];
            }
        } catch (\Exception) {
            $disk = null;
        }

        return $this->render('web/Panel/backup-targets.html.twig', [
            'targets' => $targets, 'counts' => $counts,
            'localPlans' => $localPlans,
            'disk' => $disk,
        ]);
    }

    private function accessLog(int $limit): string
    {
        $command = new Command();
        $command->setName('AccessLogTail');
        $command->setCommand('/usr/bin/tail -n '.$limit.' /var/log/nginx/access.log');

        try {
            $this->commands->execute($command, 20);

            return $command->output() ?? '';
        } catch (\Exception) {
            return '';
        }
    }
}
