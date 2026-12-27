<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Controller\Web;

use App\Module\Monitoring\Entity\DomainResourceUsage;
use App\Module\Monitoring\Entity\InstanceCpu;
use App\Module\Monitoring\Entity\InstanceDiskUsage;
use App\Module\Monitoring\Entity\InstanceLoadAverage;
use App\Module\Monitoring\Entity\InstanceMemory;
use App\Module\Monitoring\Entity\InstanceNetwork;
use App\Module\Monitoring\Service\AccessLogAnalyzer;
use App\Module\Monitoring\Service\DomainStatistics;
use App\Module\Monitoring\Service\LogReader;
use App\Module\Monitoring\Service\SpeedTest;
use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Panel\Service\EventQueue;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Monitoring uçları.
 */
final class MonitoringController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SystemInfo $systemInfo,
        private readonly DomainStatistics $domainStatistics,
        private readonly SpeedTest $speedTest,
        private readonly LogReader $logReader,
        private readonly AccessLogAnalyzer $accessLogAnalyzer,
    ) {
    }

    public function index(Request $request): Response
    {
        $hours = $request->query->getInt('hours', 24);
        if (!in_array($hours, [1, 24, 168], true)) {
            $hours = 24;
        }
        $since = new \DateTimeImmutable("-$hours hours");
        $interval = match ($hours) { 1 => 60, 24 => 3600, default => 21600 };
        $cpu = $this->history(InstanceCpu::class, $since, $interval);
        $load = $this->history(InstanceLoadAverage::class, $since, $interval);
        $network = $this->history(InstanceNetwork::class, $since, $interval);
        $system = $this->systemInfo->systemInformation();

        return $this->render('web/Monitoring/index.html.twig', [
            'hours' => $hours,
            'system' => $system,
            'cpuSamples' => $cpu,
            'loadSamples' => $load,
            'details' => $cpu ? end($cpu)->details() : null,
            'diskRates' => $this->rates($cpu, static fn ($sample) => $sample->details()['disk'] ?? null),
            'networkRates' => $this->rates($network, static fn ($sample) => [$sample->rx(), $sample->tx()]),
            'memory' => $this->latestMemory(),
            'processes' => $this->domainStatistics->topProcesses(8),
            'processTotal' => count(glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: []),
        ]);
    }

    /** Her zaman aralığının son ölçümünü grafiğe aktar. */
    private function history(string $entity, \DateTimeImmutable $since, int $interval): array
    {
        $samples = [];
        $query = $this->entityManager->createQuery(
            'SELECT m FROM '.$entity.' m WHERE m.createdAt >= :since ORDER BY m.createdAt ASC, m.id ASC'
        )->setParameter('since', $since);
        foreach ($query->toIterable() as $sample) {
            $samples[intdiv($sample->created()->getTimestamp(), $interval)] = $sample;
            $this->entityManager->detach($sample);
        }

        return array_values($samples);
    }

    private function rates(array $samples, callable $counters): array
    {
        $results = [];
        $previous = null;
        foreach ($samples as $sample) {
            $current = $counters($sample);
            $date = $sample->created();
            $timestamp = $date->getTimestamp();
            if ($previous && $current && $timestamp > $last && $current[0] >= $previous[0] && $current[1] >= $previous[1]) {
                $factor = 1048576 * ($timestamp - $last);
                $results[] = [
                    'label' => $date->format('H:i'),
                    'in' => round(($current[0] - $previous[0]) / $factor, 2),
                    'out' => round(($current[1] - $previous[1]) / $factor, 2),
                ];
            }
            $last = $timestamp;
            $previous = $current;
        }

        return $results;
    }

    /**
     * Metrik serileri: /monitoring/data/{type}
     * type: cpu|memory|disk|load|network|processes|speedtest
     */
    public function data(Request $request, string $type): Response
    {
        $limit = min(1440, max(10, (int)$request->query->get('limit', 1440))); // dakikada bir örnekle son 24 saat

        $payload = match ($type) {
            'cpu' => $this->series(InstanceCpu::class, $limit, ['value']),
            'memory' => $this->series(InstanceMemory::class, $limit, ['used', 'available', 'swapUsed']),
            'disk' => $this->series(InstanceDiskUsage::class, $limit, ['usedBytes', 'availableBytes']),
            'load' => $this->series(InstanceLoadAverage::class, $limit, ['load1', 'load5', 'load15']),
            'network' => $this->series(InstanceNetwork::class, $limit, ['rxBytes', 'txBytes']),
            'processes' => ['processes' => $this->domainStatistics->topProcesses((int)$request->query->get('limit2', 15))],
            'speedtest' => ['result' => $this->speedTest->latest()],
            default => null,
        };

        if ($payload === null) {
            return new JsonResponse(['error' => 'Unknown metric type'], 400);
        }

        return new JsonResponse(['type' => $type] + $payload);
    }

    /**
     * Domain izleme sayfası: bant genişliği
     * (DomainBandwidth), access log analizi (durum kodları, yanıt süresi),
     * disk/process. CPU/RAM ölçümleri site kullanıcısının cgroup kayıtlarından gelir.
     */
    public function domainMonitoring(Domain $site): Response
    {
        $points = [];
        $monthBytes = 0;
        $monthStart = new \DateTimeImmutable('first day of this month 00:00:00');

        $monthEnd = $monthStart->modify('+1 month');
        foreach ($site->bandwidthRecords() as $record) {
            $day = $record->day();

            if ($day === null) {
                continue;
            }

            $points[] = ['day' => $day->format('Y-m-d'), 'rx' => $record->rx(), 'tx' => $record->tx()];

            if ($day >= $monthStart && $day < $monthEnd) {
                $monthBytes += $record->rx() + $record->tx();
            }
        }

        usort($points, fn (array $a, array $b) => strcmp($a['day'], $b['day']));

        $accessRaw = $this->logReader->readDomainLog($site, 'access', 2000);

        $usage = $this->entityManager->createQueryBuilder()
            ->select('u')->from(DomainResourceUsage::class, 'u')
            ->where('u.domain = :domain AND u.createdAt >= :since')
            ->setParameter('domain', $site)->setParameter('since', new \DateTimeImmutable('-24 hours'))
            ->orderBy('u.createdAt', 'ASC')->addOrderBy('u.id', 'ASC')->getQuery()->getResult();
        $resources = [];
        foreach ($usage as $record) {
            $resources[] = ['label' => $record->created()->format('H:i'), 'cpu' => $record->cpuPercent(),
                'ram' => round($record->memoryBytes() / 1048576, 1)];
        }

        return $this->render('web/Monitoring/domain.html.twig', [
            'resources' => $resources,
            'hourly' => $this->accessLogAnalyzer->hourly($accessRaw),
            'domain' => $site,
            'points' => $points,
            'monthBytes' => $monthBytes,
            'bandwidthLimitBytes' => $site->account()?->bandwidthLimitBytes(),
            'bandwidthLimitExceeded' => $this->domainStatistics->bandwidthLimitExceeded($site),
            'access' => $this->accessLogAnalyzer->analyze($accessRaw),
            'accessAvailable' => trim($accessRaw) !== '',
        ]);
    }

    /**
     * Site bant genişliği (DomainStatistics kayıtları + limit bilgisi).
     */
    public function bandwidth(Domain $site): Response
    {
        $domain = $site->getDomainName();
        $records = [];

        foreach ($site->bandwidthRecords() as $record) {
            $records[] = [
                'day' => $record->day()?->format('Y-m-d'),
                'rxBytes' => $record->rx(),
                'txBytes' => $record->tx(),
            ];
        }

        return new JsonResponse([
            'uuid' => $site->uuid(),
            'accountUuid' => $site->account()->uuid(),
            'domainName' => $domain,
            'bandwidthLimitBytes' => $site->account()?->bandwidthLimitBytes(),
            'bandwidthLimitExceeded' => $this->domainStatistics->bandwidthLimitExceeded($site),
            'records' => $records,
        ]);
    }

    /**
     * Hız testini çalıştırır (POST).
     */
    public function speedTest(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return new JsonResponse(['result' => $this->speedTest->latest()]);
        }

        if (!$this->isCsrfTokenValid('speedtest', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $result = $this->speedTest->run();
        } catch (\RuntimeException) {
            return $this->json(['error' => 'speed_test_failed'], 502);
        }
        EventQueue::addEvent(EventQueue::EVENT_SPEED_TEST, $this->getUser(), []);

        return new JsonResponse(['result' => $result]);
    }

    private function latestMemory(): ?array
    {
        return $this->series(InstanceMemory::class, 1, ['used', 'available', 'swapUsed'])['points'][0] ?? null;
    }

    /** Select only the values used by the chart, excluding CPU details and internal IDs. */
    private function series(string $entityClass, int $limit, array $fields): array
    {
        $columns = array_map(static fn (string $field): string => 'm.'.$field, $fields);
        $records = $this->entityManager->createQueryBuilder()
            ->select('m.createdAt', ...$columns)
            ->from($entityClass, 'm')
            ->orderBy('m.createdAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getArrayResult();

        $points = [];
        foreach (array_reverse($records) as $record) {
            $time = $record['createdAt'];
            unset($record['createdAt']);
            // DBAL may return BIGINT counters as decimal strings.
            $points[] = [
                'createdAt' => $time->format(\DateTimeInterface::ATOM),
                'values' => array_map(static fn ($value) => is_string($value) ? (int) $value : $value, $record),
            ];
        }

        return ['points' => $points];
    }
}
