<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Controller\Api;

use App\Module\Monitoring\Entity\InstanceCpu;
use App\Module\Monitoring\Entity\InstanceDiskUsage;
use App\Module\Monitoring\Entity\InstanceLoadAverage;
use App\Module\Monitoring\Entity\InstanceMemory;
use App\Module\Monitoring\Entity\InstanceNetwork;
use App\Module\Monitoring\Service\DomainResourceCollector;
use App\Module\Monitoring\Service\DomainStatistics;
use App\Module\Monitoring\Service\LogReader;
use App\Module\Monitoring\Service\SpeedTest;
use App\Module\Monitoring\Service\SystemInfo;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Monitoring + sistem + canlı log API endpoint'leri.
 * ApiTokenAuthenticator (X-API-KEY) ile korunur (security.yaml ^/api firewall).
 */
#[Route('/api')]
final class MonitoringApiController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SystemInfo $systemInfo,
        private readonly LogReader $logReader,
        private readonly SpeedTest $speedTest,
        private readonly DomainResourceCollector $domainResourceCollector,
        private readonly DomainStatistics $statistics,
    ) {
    }

    #[Route('/monitoring/latest', name: 'api_monitoring_latest', methods: ['GET'])]
    public function monitoringLatest(): JsonResponse
    {
        return $this->json([
            'cpu' => $this->fetchLatest(InstanceCpu::class),
            'memory' => $this->fetchLatest(InstanceMemory::class),
            'disk' => $this->fetchLatest(InstanceDiskUsage::class),
            'load' => $this->fetchLatest(InstanceLoadAverage::class),
            'network' => $this->fetchLatest(InstanceNetwork::class),
            'processes' => $this->topProcesses(),
        ]);
    }

    #[Route('/monitoring/processes', name: 'api_monitoring_processes', methods: ['GET'])]
    public function monitoringProcesses(): JsonResponse
    {
        return $this->json(['processes' => $this->topProcesses()]);
    }

    /**
     * Site başına kaynak kullanımı (cgroup örnekleri).
     */
    #[Route('/monitoring/domains', name: 'api_monitoring_domains', methods: ['GET'])]
    public function monitoringDomains(): JsonResponse
    {
        return $this->json(['domains' => $this->domainResourceCollector->latestPerDomain()]);
    }

    #[Route('/monitoring/speedtest', name: 'api_monitoring_speedtest', methods: ['GET', 'POST'])]
    public function monitoringSpeedTest(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            try {
                return $this->json(['result' => $this->speedTest->run()]);
            } catch (\RuntimeException) {
                return $this->json(['error' => 'speed_test_failed'], 502);
            }
        }

        return $this->json(['result' => $this->speedTest->latest()]);
    }

    #[Route('/system/info', name: 'api_system_info', methods: ['GET'])]
    public function systemInfo(): JsonResponse
    {
        return $this->json($this->systemInfo->systemInformation());
    }

    #[Route('/services/status', name: 'api_services_status', methods: ['GET'])]
    public function servicesStatus(): JsonResponse
    {
        return $this->json($this->systemInfo->servicesStatus());
    }

    // -------------------------------------------------------------------------
    // Canlı log takibi (offset bazlı polling)
    // -------------------------------------------------------------------------

    #[Route('/logs/system/{log}/tail', name: 'api_logs_system_tail', methods: ['GET'])]
    public function tailSystemLog(Request $request, string $log): JsonResponse
    {
        return $this->tail($request, $this->logReader->systemLogPath($log));
    }

    #[Route(
        '/account/{account}/domain/{domain}/logs/{type}/tail',
        name: 'api_logs_domain_tail',
        requirements: ['account' => Requirement::UUID_V4, 'type' => 'access|error|php'],
        defaults: ['_scope' => 'domain'],
        methods: ['GET'],
    )]
    public function tailDomainLog(Request $request, Domain $site, string $type): JsonResponse
    {
        $chunk = $this->logReader->tailDomain($site, $type, $request->query->getInt('offset'));

        return $this->json($chunk ?? throw $this->createNotFoundException());
    }

    private function tail(Request $request, ?string $path): JsonResponse
    {
        if (null === $path) {
            throw $this->createNotFoundException();
        }

        $offset = max(0, $request->query->getInt('offset'));

        return $this->json($this->logReader->tailSince($path, $offset) + ['path' => $path]);
    }

    private function topProcesses(): array
    {
        return array_map(static fn (array $process): array => [
            'user' => $process['user'],
            'pid' => $process['pid'],
            'cpu' => $process['cpu'],
            'mem' => $process['mem'],
            'command' => $process['command'],
        ], $this->statistics->topProcesses());
    }

    private function fetchLatest(string $entityClass): ?array
    {
        $record = $this->entityManager->getRepository($entityClass)->findOneBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);

        if (!$record) {
            return null;
        }

        return [
            'uuid' => $record->uuid(),
            'createdAt' => $record->created()->format(\DateTimeInterface::ATOM),
            'value' => $record instanceof InstanceCpu ? $record->value() : null,
            'used' => match (true) {
                $record instanceof InstanceMemory => $record->used(),
                $record instanceof InstanceDiskUsage => $record->usedBytes(),
                default => null,
            },
        ] + match (true) {
            $record instanceof InstanceLoadAverage => [
                'load1' => $record->load1(), 'load5' => $record->load5(), 'load15' => $record->load15(),
            ],
            $record instanceof InstanceNetwork => ['rxBytes' => $record->rx(), 'txBytes' => $record->tx()],
            default => [],
        };
    }
}
