<?php

declare(strict_types=1);

namespace App\Module\Backup\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Account\Service\Accounts;
use App\Module\Backup\Entity\BackupPlan;
use App\Module\Backup\Entity\BackupPlanRun;
use App\Module\Backup\Entity\BackupTarget;
use App\Module\Backup\Service\ArchiveName;
use App\Module\Backup\Service\Archiver;
use App\Module\Backup\Service\Destination\S3Destination;
use App\Module\Backup\Service\Plans;
use App\Module\Backup\Service\Scheduler;
use App\Module\Operation\Service\Queue;
use App\Module\Panel\Service\ExternalConnections;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backup yönetimi.
 */
final class BackupController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Accounts $accounts,
        private readonly Archiver $archiver,
        private readonly Plans $plans,
        private readonly Scheduler $scheduler,
        private readonly Queue $queue,
    ) {
    }

    public function index(): Response
    {
        $archiveAvailable = true;
        try {
            $backups = $this->archiver->list();
        } catch (\RuntimeException $error) {
            $archiveAvailable = false;
            $backups = [];
        }
        $plans = $this->plans->all();
        $domains = $this->entityManager->getRepository(Domain::class)->findBy([], ['domainName' => 'ASC']);

        $owners = [];
        foreach ($domains as $domain) {
            $owners[$domain->getDomainName()] = $domain;
        }
        foreach ($backups as $index => $backup) {
            $name = explode('_', $backup['file'], 2)[0];
            $backups[$index]['owner'] = isset($owners[$name]) && ArchiveName::belongs($owners[$name], $backup['file'])
                ? $name : null;
        }

        // Depolama özeti + son plan çalıştırmaları (sağ kolon)
        $totalSize = array_sum(array_column($backups, 'size'));

        $recentRuns = $this->entityManager
            ->getRepository(BackupPlanRun::class)
            ->findBy([], ['startedAt' => 'DESC'], 5);

        return $this->render('web/Backup/index.html.twig', [
            'backups' => $backups,
            'archiveAvailable' => $archiveAvailable,
            'plans' => $plans,
            'domains' => $domains,
            'totalSize' => $totalSize,
            'recentRuns' => $recentRuns,
        ]);
    }

    public function domainBackups(Domain $site): Response
    {
        $candidates = $this->entityManager->createQueryBuilder()
            ->select('p', 'a', 'd')
            ->from(BackupPlan::class, 'p')
            ->leftJoin('p.account', 'a')
            ->leftJoin('p.site', 'd')
            ->where('p.account IS NULL OR p.account = :owner')
            ->andWhere('p.site IS NULL OR p.site = :site')
            ->setParameter('owner', $site->account())
            ->setParameter('site', $site)
            ->orderBy('p.name', 'ASC')
            ->getQuery()->getResult();

        $plans = [];
        foreach ($candidates as $plan) {
            if (!$plan->covers($site)) {
                continue;
            }

            $plans[] = [
                'plan' => $plan,
                'runs' => $this->entityManager
                    ->getRepository(BackupPlanRun::class)
                    ->findBy(['plan' => $plan->id()], ['startedAt' => 'DESC'], 5),
            ];
        }

        $archives = [];
        $available = true;
        $admin = $this->isGranted('ROLE_ADMIN');
        if ($admin) {
            try {
                $archives = array_filter($this->archiver->list(), fn (array $row) => ArchiveName::belongs($site, $row['file']));
            } catch (\RuntimeException $error) {
                $available = false;
            }
        }

        return $this->render('web/Backup/domain.html.twig', [
            'domain' => $site,
            'backups' => $archives,
            'archiveAvailable' => $available,
            'targets' => $admin ? $this->entityManager->getRepository(BackupTarget::class)->findBy([], ['name' => 'ASC']) : [],
            'plans' => $plans,
        ]);
    }

    private function validate(Request $request, ?string $file = null): void
    {
        $url = $request->getBaseUrl().$request->getPathInfo();
        $key = null === $file ? $url : $url.':'.$file;
        if (!$this->isCsrfTokenValid($key, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function archive(Request $request): string
    {
        $file = $request->request->getString('file');
        $this->validate($request, $file);
        $site = $request->attributes->get('site');
        if ($site && !ArchiveName::belongs($site, $file)) {
            throw $this->createNotFoundException();
        }

        return $file;
    }

    private function redirectAfter(Request $request, string $route = 'panelix_backups'): Response
    {
        $site = $request->attributes->get('site');
        if (!$site) {
            return $this->redirectToRoute($route);
        }

        return $this->redirectToRoute('panelix_domain_backups', [
            'account' => $site->account()->uuid(),
            'domain' => $site->getDomainName(),
        ]);
    }

    private function site(Request $request): Domain
    {
        return $request->attributes->get('site') ?? $this->entityManager->getRepository(Domain::class)
            ->findOneBy(['domainName' => mb_strtolower(trim($request->request->getString('domainName')))])
            ?? throw $this->createNotFoundException();
    }

    public function create(Request $request): Response
    {
        $this->validate($request);
        $domain = $this->site($request);

        try {
            $file = $this->archiver->create($domain);
            $this->addFlash('success', sprintf('Yedek oluşturuldu: %s', basename($file)));
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Yedekleme işlemi tamamlanamadı. Ayarları kontrol edin.');
        }

        return $this->redirectAfter($request);
    }

    public function verify(Request $request): Response
    {
        $file = $this->archive($request);
        try {
            $this->archiver->verify($file);
            $this->addFlash('success', 'Yedek doğrulandı.');
        } catch (\Exception) {
            $this->addFlash('danger', 'Yedek doğrulanamadı.');
        }

        return $this->redirectAfter($request);
    }

    public function delete(Request $request): Response
    {
        $file = $this->archive($request);

        try {
            $this->archiver->delete($file);
            $this->addFlash('success', 'Yedek silindi.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Yedekleme işlemi tamamlanamadı. Ayarları kontrol edin.');
        }

        return $this->redirectAfter($request);
    }

    public function download(Request $request): Response
    {
        $file = $this->archive($request);

        if (!in_array($file, array_column($this->archiver->list(), 'file'), true)) {
            throw $this->createNotFoundException();
        }
        $response = new \Symfony\Component\HttpFoundation\StreamedResponse(fn () => $this->archiver->stream($file));

        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . basename($file) . '"');

        return $response;
    }

    public function restore(Request $request): Response
    {
        $file = $this->archive($request);
        $domain = $this->site($request);

        if (!ArchiveName::belongs($domain, $file)) {
            throw $this->createNotFoundException();
        }

        try {
            $this->archiver->restore($domain, $file);
            $this->addFlash('success', 'Yedek geri yüklendi.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Yedekleme işlemi tamamlanamadı. Ayarları kontrol edin.');
        }

        return $this->redirectAfter($request);
    }

    // -------------------------------------------------------------------------
    // Backup planları
    // -------------------------------------------------------------------------

    /**
     * Planlar + son çalıştırmalar.
     */
    public function plans(): Response
    {
        $plans = $this->plans->all();

        $runsByPlan = [];

        $runs = $this->entityManager->createQuery(
            'SELECT r FROM '.BackupPlanRun::class.' r WHERE (SELECT COUNT(n.id) FROM '.BackupPlanRun::class.' n
             WHERE n.plan = r.plan AND (n.startedAt > r.startedAt OR (n.startedAt = r.startedAt AND n.id > r.id))) < 5
             ORDER BY r.startedAt DESC, r.id DESC'
        )->getResult();
        foreach ($runs as $run) {
            $runsByPlan[$run->plan()->uuid()][] = $run;
        }

        $targets = $this->entityManager->getRepository(BackupTarget::class)->findBy([], ['name' => 'ASC']);

        return $this->render('web/Backup/plans.html.twig', [
            'plans' => $plans,
            'runsByPlan' => $runsByPlan,
            'accounts' => $this->entityManager->getRepository(Account::class)->findBy([], ['name' => 'ASC']),
            'targets' => $targets,
            'domains' => $this->entityManager->getRepository(Domain::class)->findBy([], ['domainName' => 'ASC']),
        ]);
    }

    private function scope(Request $request): Account|Domain|null
    {
        if ($site = $request->attributes->get('site')) {
            return $site;
        }

        $input = $request->request;
        $selection = $input->getString('selection');
        if ($input->has('selection')) {
            [$scope, $value] = array_pad(explode(':', $selection, 2), 2, '');
            if ($scope === BackupPlan::SCOPE_DOMAIN) {
                $uuid = Uuid::parse($value) ?? throw new \InvalidArgumentException();

                return $this->entityManager->getRepository(Domain::class)->findOneBy(['uuid' => $uuid])
                    ?? throw new \InvalidArgumentException();
            }

            return match (true) {
                $scope === BackupPlan::SCOPE_ACCOUNT => $this->accounts->find($value) ?? throw new \InvalidArgumentException(),
                $selection === BackupPlan::SCOPE_ALL => null,
                default => throw new \InvalidArgumentException(),
            };
        }

        return match ($input->getString('scope', BackupPlan::SCOPE_ALL)) {
            BackupPlan::SCOPE_DOMAIN => $this->site($request),
            BackupPlan::SCOPE_ACCOUNT => $this->accounts->find($input->getString('account')) ?? throw new \InvalidArgumentException(),
            BackupPlan::SCOPE_ALL => null,
            default => throw new \InvalidArgumentException(),
        };
    }

    /**
     * Plan oluşturma ve düzenleme (POST).
     */
    public function savePlan(Request $request, ?string $plan = null): Response
    {
        $this->validate($request);
        $input = $request->request;
        $uuid = $plan;
        if ($input->has('uuid')) {
            throw $this->createAccessDeniedException();
        }
        $plan = $uuid === null ? new BackupPlan() : $this->plans->find($uuid);
        if (!$plan) {
            throw $this->createNotFoundException();
        }

        try {
            $name = trim($input->getString('name'));
            $existing = $this->entityManager->getRepository(BackupPlan::class)->findOneBy(['name' => $name]);
            if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}$/uD', $name) || ($existing && $existing !== $plan)) {
                throw new \InvalidArgumentException('Invalid plan name.');
            }

            $hour = $input->getString('hour', '2');
            $minute = $input->getString('minute', '30');
            if ($input->has('time')) {
                $time = $input->getString('time');
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time)) {
                    throw new \InvalidArgumentException();
                }
                [$hour, $minute] = explode(':', $time);
            }
            $hourly = $uuid && $plan->hour() === '*' && $hour === '*';
            $local = $input->getInt('keepLocal', 3);
            $remote = $input->getInt('keepRemote', 3);
            if ((!$hourly && (!ctype_digit($hour) || (int) $hour > 23)) || !ctype_digit($minute) || (int) $minute > 59
                || min($local, $remote) < 0 || max($local, $remote) > 999999) {
                throw new \InvalidArgumentException();
            }

            $scope = $this->scope($request);

            $key = $input->getString('target');
            $destination = $input->getString('destination', BackupPlan::DESTINATION_LOCAL);
            if ($key !== '') {
                $target = $this->findTarget($key) ?? throw new \InvalidArgumentException();
            } elseif ($destination === BackupPlan::DESTINATION_LOCAL) {
                $target = null;
            } else {
                $target = $this->plans->register($this->configureTarget($request, $name));
            }

            $plan->setTarget($target);
            $plan->setName($name);
            $plan->setEnabled($input->getString('enabled', '1') !== '0');
            $plan->setMinute((string) (int) $minute);
            $plan->setHour($hourly ? '*' : (string) (int) $hour);
            if (!$uuid) {
                $plan->setDayOfMonth($input->getString('dayOfMonth', '*'));
                $plan->setMonth($input->getString('month', '*'));
                $plan->setDayOfWeek($input->getString('dayOfWeek', '*'));
            }
            $plan->setKeepLocal($local);
            $plan->setKeepRemote($remote);
            $plan->select($scope);
            $this->entityManager->persist($plan);
            $this->entityManager->flush();
            $this->addFlash('success', $uuid ? 'Yedekleme planı güncellendi.' : 'Yedekleme planı oluşturuldu.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Yedekleme işlemi tamamlanamadı. Ayarları kontrol edin.');
        }

        return $this->redirectAfter($request, 'panelix_backup_plans');
    }

    /**
     * Plan silme (POST).
     */
    public function planDelete(Request $request, string $plan): Response
    {
        $this->validate($request);
        $schedule = $this->plans->find($plan) ?? throw $this->createNotFoundException();

        $this->plans->delete($schedule);

        $this->addFlash('success', 'Yedekleme planı silindi.');

        return $this->redirectToRoute('panelix_backup_plans');
    }

    /**
     * Planı hemen çalıştır (POST).
     */
    public function planRun(Request $request, string $plan): Response
    {
        $this->validate($request);
        $schedule = $this->plans->find($plan) ?? throw $this->createNotFoundException();

        try {
            $target = $this->scheduler->target($schedule);
        } catch (\DomainException $error) {
            $this->addFlash('danger', $error->getMessage());

            return $this->redirectToRoute('panelix_backup_plans');
        }

        $operation = $this->queue
            ->type('backup.plan')
            ->key(hash('sha256', json_encode($target['payload'], JSON_THROW_ON_ERROR).date('YmdHi')))
            ->actor($this->getUser())
            ->account($target['account'])
            ->resource('backup_plan', $schedule->id())
            ->payload($target['payload'])
            ->cancellable()
            ->launch();

        $this->addFlash('success', sprintf('Plan "%s" kuyruğa alındı', $schedule->name()));

        return $this->redirectToRoute('panelix_operation', ['operation' => $operation->uuid()]);
    }

    private function configureTarget(Request $request, string $name): BackupTarget
    {
        $input = $request->request;

        return match ($input->getString('destination')) {
            BackupPlan::DESTINATION_SFTP => BackupTarget::sftp(
                $name,
                trim($input->getString('sftpHost')),
                $input->getInt('sftpPort', 22),
                trim($input->getString('sftpUser')),
                $input->getString('sftpPath'),
            ),
            BackupPlan::DESTINATION_S3 => BackupTarget::s3(
                $name,
                trim($input->getString('s3Endpoint')),
                trim($input->getString('s3Bucket')),
                trim($input->getString('s3Region')),
                trim($input->getString('s3AccessKey')),
                $input->getString('s3SecretKey'),
                $input->getString('s3PathPrefix'),
            ),
            default => throw new \InvalidArgumentException('Geçersiz yedek hedefi.'),
        };
    }

    private function findTarget(string $uuid): ?BackupTarget
    {
        $uuid = Uuid::parse($uuid);

        return $uuid === null ? null : $this->entityManager->getRepository(BackupTarget::class)->findOneBy(['uuid' => $uuid]);
    }

    public function target(
        Request $request,
        S3Destination $s3,
        ExternalConnections $connections,
        string $action,
        ?string $target = null,
    ): Response {
        $this->validate($request);
        $target = null === $target ? null : ($this->findTarget($target) ?? throw $this->createNotFoundException());
        if ($target && $target->destination() === 'drive' && 'test' !== $action) {
            return $this->redirectToRoute('panelix_integrations');
        }

        if ('create' === $action || 'edit' === $action) {
            $name = trim($request->request->getString('name'));
            try {
                $this->plans->saveTarget($target, $this->configureTarget($request, $name));
                $this->addFlash('success', 'Hedef kaydedildi. Bağlantıyı ayrıca doğrulayın.');
            } catch (\Exception) {
                $this->addFlash('danger', 'Hedef kaydedilemedi. Bağlantı bilgilerini kontrol edin.');
            }
        } else {
            if ($action === 'delete') {
                if ($this->entityManager->getRepository(BackupPlan::class)->count(['target' => $target])) {
                    $this->addFlash('danger', 'Bu hedef bir planda kullanılıyor.');
                } else {
                    $this->entityManager->remove($target);
                    $this->entityManager->flush();
                    $this->addFlash('success', 'Hedef kaldırıldı.');
                }
            } elseif ($action === 'test') {
                $plan = new BackupPlan();
                $plan->setTarget($target);
                try {
                    if ($plan->destination() === 'drive') {
                        $connections->drive();
                    } elseif ($plan->sftpConfigured()) {
                        $this->scheduler->checkSftp($plan);
                    } elseif ($plan->s3Configured()) {
                        $s3->listObjects($plan, (string) $plan->s3PathPrefix());
                    } else {
                        throw new \RuntimeException();
                    }
                    $target->reachable = true;
                } catch (\Exception) {
                    $target->reachable = false;
                }
                $target->checked = time();
                $this->entityManager->flush();
                $this->addFlash($target->reachable ? 'success' : 'danger', $target->reachable ? 'Bağlantı doğrulandı.' : 'Bağlantı doğrulanamadı.');
            } else {
                throw $this->createNotFoundException();
            }
        }

        return $this->redirectToRoute('panelix_backup_targets');
    }
}
