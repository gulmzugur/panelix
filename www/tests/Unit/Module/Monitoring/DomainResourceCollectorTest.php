<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Monitoring;

use App\Module\Monitoring\Entity\DomainResourceUsage;
use App\Module\Monitoring\Service\DomainResourceCollector;
use App\Module\Site\Entity\Domain;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

final class DomainResourceCollectorTest extends TestCase
{
    public function testPartialSamplesAreAssignedOnlyToTheMatchingUser(): void
    {
        $first = new Domain();
        $first->setUser('first');
        $second = new Domain();
        $second->setUser('second');
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findAll')->willReturn([$first, $second]);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getRepository')->with(Domain::class)->willReturn($repository);
        $manager->expects(self::once())->method('persist')->willReturnCallback(
            static function (DomainResourceUsage $usage) use ($second): void {
                self::assertSame($second, $usage->domain());
                self::assertSame(524288000, $usage->memoryBytes());
                self::assertSame(7, $usage->processCount());
            }
        );
        $manager->expects(self::once())->method('flush');

        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::exactly(4))->method('execute')->willReturnCallback(
            static function (Command $command): void {
                if ($command->name() === 'UserId') {
                    $command->setOutput(str_contains($command->command(), 'first') ? '1000' : '1001');
                    return;
                }
                $command->setOutput(
                    "tail: /sys/fs/cgroup/user.slice/user-1000.slice/cpu.stat: No such file or directory\n"
                    ."==> /sys/fs/cgroup/user.slice/user-1001.slice/memory.current <==\n524288000\n"
                    ."==> /sys/fs/cgroup/user.slice/user-1001.slice/pids.current <==\n7\n"
                );
                throw new \RuntimeException('One sample unavailable');
            }
        );

        (new DomainResourceCollector($manager, $executor, useProcfs: false))->collectAll();
    }

    public function testSitesWithoutSystemUsersDoNotTriggerSampling(): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findAll')->willReturn([new Domain()]);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getRepository')->willReturn($repository);
        $manager->expects(self::never())->method('persist');
        $manager->expects(self::never())->method('flush');
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::never())->method('execute');

        (new DomainResourceCollector($manager, $executor, useProcfs: false))->collectAll();
    }
}
