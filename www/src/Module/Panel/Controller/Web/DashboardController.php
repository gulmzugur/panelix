<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use App\Module\Monitoring\Entity\InstanceCpu;
use App\Module\Monitoring\Entity\InstanceDiskUsage;
use App\Module\Monitoring\Entity\InstanceMemory;
use App\Module\Monitoring\Entity\InstanceNetwork;
use App\Module\Monitoring\Service\NetworkTraffic;
use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Operation\Entity\Operation;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SystemInfo $system,
    ) {
    }

    public function index(): Response
    {
        $user = $this->getUser();
        if ($user instanceof AccountUser) {
            $uuid = $user->account()?->uuid() ?? throw $this->createAccessDeniedException();

            return $this->redirectToRoute('panelix_account', ['account' => $uuid]);
        }
        $admin = $this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SUPER_ADMIN');

        $series = [];
        $latest = [];
        foreach (['cpu' => InstanceCpu::class, 'memory' => InstanceMemory::class, 'disk' => InstanceDiskUsage::class, 'network' => InstanceNetwork::class] as $key => $entity) {
            $samples = $this->em->getRepository($entity)->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC'], 15);
            $latest[$key] = $samples[0] ?? null;
            $points = [];
            foreach (array_reverse($samples) as $sample) {
                $points[] = match ($key) {
                    'cpu' => $sample->value(),
                    'memory' => $sample->used(),
                    'disk' => $sample->usedBytes(),
                    'network' => $sample->rx() + $sample->tx(),
                };
            }
            $series[$key] = self::chart($points);
        }

        $daily = NetworkTraffic::totals($this->em->getConnection(), new \DateTimeImmutable('today'));
        $traffic = $daily ? array_sum($daily) : null;

        $sites = $admin ? $this->em->createQueryBuilder()
            ->select('d', 'a')
            ->from(Domain::class, 'd')
            ->join('d.account', 'a')
            ->orderBy('d.createdAt', 'DESC')
            ->addOrderBy('d.id', 'DESC')
            ->getQuery()->getResult() : [];

        return $this->render('web/Dashboard/index.html.twig', $latest + [
            'series' => $series,
            'trafficToday' => $traffic,
            'system' => $this->system->systemInformation(),
            'services' => $this->system->servicesStatus(),
            'operations' => $admin ? $this->em->getRepository(Operation::class)->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC'], 4) : [],
            'admin' => $admin,
            'sites' => $sites,
            'accounts' => $admin ? $this->em->createQuery(
                'SELECT a, d FROM '.Account::class.' a LEFT JOIN a.domains d ORDER BY a.name'
            )->getResult() : [],
        ]);
    }

    private static function chart(array $values): string
    {
        if (count($values) < 2) {
            return '';
        }
        $min = min($values);
        $range = max(1, max($values) - $min);
        $path = '';
        foreach ($values as $i => $value) {
            $path .= ($i ? ' L' : 'M').round(84 * $i / (count($values) - 1), 1).' '.round(44 - 36 * ($value - $min) / $range, 1);
        }

        return $path;
    }
}
