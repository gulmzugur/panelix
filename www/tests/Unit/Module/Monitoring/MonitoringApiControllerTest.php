<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Monitoring;

use App\Module\Monitoring\Controller\Api\MonitoringApiController;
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
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;

final class MonitoringApiControllerTest extends TestCase
{
    public function testSpeedTestUsesTheSymfonyRequest(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $speed = $this->createMock(SpeedTest::class);
        $speed->expects(self::once())->method('latest')->willReturn(['downloadBps' => 1]);
        $speed->expects(self::once())->method('run')->willReturn(['downloadBps' => 2]);
        $controller = new MonitoringApiController(
            $em, new SystemInfo(), new LogReader(), $speed, new DomainResourceCollector($em), $this->createMock(DomainStatistics::class),
        );
        $controller->setContainer(new Container());
        foreach (['GET' => 1, 'POST' => 2] as $method => $expected) {
            $response = $controller->monitoringSpeedTest(Request::create('/api/monitoring/speedtest', $method));
            self::assertSame($expected, json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR)['result']['downloadBps']);
        }
    }

    public function testLatestSamplesKeepZeroAndReturnMeasuredValues(): void
    {
        $cpu = new InstanceCpu();
        $cpu->setValue(0);
        $memory = new InstanceMemory();
        $memory->setUsed(1024);
        $disk = new InstanceDiskUsage();
        $disk->setUsedBytes(4096);
        $load = new InstanceLoadAverage();
        $load->setLoad1(0.25);
        $load->setLoad5(0.5);
        $load->setLoad15(0.75);
        $network = new InstanceNetwork();
        $network->setRxBytes(15);
        $network->setTxBytes(20);

        $em = $this->createMock(EntityManagerInterface::class);
        $repositories = [];
        foreach ([$cpu, $memory, $disk, $load, $network] as $sample) {
            $sample->setCreatedAt(new \DateTimeImmutable());
            $repository = $this->createMock(EntityRepository::class);
            $repository->expects(self::once())->method('findOneBy')->with([], ['createdAt' => 'DESC', 'id' => 'DESC'])->willReturn($sample);
            $repositories[] = [$sample::class, $repository];
        }
        $em->method('getRepository')->willReturnMap($repositories);
        $controller = new MonitoringApiController($em, new SystemInfo(), new LogReader(), new SpeedTest(), new DomainResourceCollector($em), $this->createMock(DomainStatistics::class));
        $controller->setContainer(new Container());
        $result = json_decode($controller->monitoringLatest()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(0, $result['cpu']['value']);
        self::assertNull($result['cpu']['used']);
        self::assertSame(1024, $result['memory']['used']);
        self::assertSame(4096, $result['disk']['used']);
        self::assertSame(0.25, $result['load']['load1']);
        self::assertSame(0.5, $result['load']['load5']);
        self::assertSame(0.75, $result['load']['load15']);
        self::assertSame(15, $result['network']['rxBytes']);
        self::assertSame(20, $result['network']['txBytes']);
    }
}
