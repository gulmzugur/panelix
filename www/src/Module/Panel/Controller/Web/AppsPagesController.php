<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\CronJob\Entity\CronJob;
use App\Module\Deploy\Entity\Deployment;
use App\Module\Operation\Entity\Operation;
use App\Module\Operation\Service\Queue;
use App\Module\Panel\Service\ModuleDirectory;
use App\Module\Panel\Service\PackageCatalog;
use App\Module\Site\Entity\Domain;
use App\Module\Supervisor\Entity\SupervisorProcess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class AppsPagesController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function deployments(Request $request, ModuleDirectory $directory): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Git ve Yayınlama',
                'description' => 'İşlem yapmak istediğiniz siteyi seçin.',
                'management' => 'Yayın geçmişi',
                'target' => 'panelix_domain_deploy',
                'sites' => $directory->sites(),
            ]);
        }

        $deployments = $this->em->createQuery(
            'SELECT r, d, a FROM '.Deployment::class.' r JOIN r.domain d JOIN d.account a ORDER BY r.id DESC'
        )->setMaxResults(100)->getResult();
        $sites = $this->em->createQuery(
            'SELECT d, a FROM '.Domain::class.' d JOIN d.account a ORDER BY d.domainName'
        )->getResult();

        return $this->render('web/Panel/deployments.html.twig', [
            'deployments' => $deployments,
            'sites' => $sites,
        ]);
    }

    public function cron(Request $request, ModuleDirectory $directory): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Zamanlanmış Görevler',
                'description' => 'İşlem yapmak istediğiniz siteyi seçin.',
                'management' => 'Tüm görevler',
                'target' => 'panelix_domain_cron_jobs',
                'sites' => $directory->sites(),
            ]);
        }

        $jobs = $this->em->createQuery(
            'SELECT r, d, a FROM '.CronJob::class.' r LEFT JOIN r.domain d LEFT JOIN d.account a ORDER BY r.id DESC'
        )->setMaxResults(200)->getResult();

        return $this->render('web/Panel/cron.html.twig', [
            'jobs' => $jobs,
        ]);
    }

    public function supervisors(Request $request, ModuleDirectory $directory): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Supervisor',
                'description' => 'İşlem yapmak istediğiniz siteyi seçin.',
                'management' => 'Tüm Supervisor süreçleri',
                'target' => 'panelix_domain_supervisor',
                'sites' => $directory->sites(true),
            ]);
        }

        $processes = $this->em->createQuery(
            'SELECT r, d, a FROM '.SupervisorProcess::class.' r LEFT JOIN r.domain d LEFT JOIN d.account a ORDER BY r.id DESC'
        )->setMaxResults(200)->getResult();

        return $this->render('web/Panel/supervisors.html.twig', [
            'processes' => $processes,
        ]);
    }

    public function catalog(Request $request, PackageCatalog $catalog): Response
    {
        if ($request->query->get('view') !== 'details') {
            return $this->render('web/Panel/directory.html.twig', [
                'heading' => 'Paket Kataloğu',
                'description' => 'Kurulum veya yapılandırma için bir bileşen seçin.',
                'management' => 'Paket kurulumu',
                'links' => [
                    'panelix_runtimes' => ['Çalışma Ortamları', 'PHP, Node.js, Python, Go'],
                    'panelix_redis' => ['Redis', 'Önbellek'],
                    'panelix_docker' => ['Docker', 'Hesap konteynerleri'],
                ],
            ]);
        }

        return $this->render('web/Panel/catalog.html.twig', [
            'catalog' => $catalog->packages(),
        ]);
    }

    #[IsCsrfTokenValid('install-package', tokenKey: '_csrf_token')]
    public function install(Request $request, PackageCatalog $catalog, Queue $queue): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $package = $request->request->getString('package');
        $candidate = $request->request->getString('candidate');
        $row = $catalog->packages()[$package] ?? null;
        if (!$row || !$row['available'] || $candidate !== $row['candidate']) {
            $this->addFlash('warning', 'Paket veya sürüm artık uygun değil.');
            return $this->redirectToRoute('panelix_catalog', ['view' => 'details']);
        }
        $prefix = 'package:'.hash('sha256', $package.'@'.$candidate);
        $last = $this->em->getRepository(Operation::class)->findOneBy(
            ['type' => 'package.install', 'resourceType' => $package], ['id' => 'DESC']
        );
        if (!$last || $last->status()->finished()) {
            $last = $queue->type('package.install')->key(hash('sha256', $prefix.':'.($last?->id() ?? 0)))
                ->actor($this->getUser())->resource($package)->payload(compact('package', 'candidate'))->retries(0)->launch();
        }
        return $this->redirectToRoute('panelix_operation', ['operation' => $last->uuid()]);
    }
}
