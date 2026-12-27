<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Monitoring;

use App\Module\Monitoring\Service\SystemInfo;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use PHPUnit\Framework\TestCase;

final class SystemInfoTest extends TestCase
{
    public function testInactiveServicesAreDistinctFromUninstalledUnits(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->method('execute')->willReturnCallback(static function (Command $command): void {
            self::assertStringContainsString('systemctl show', $command->command());
            $command->setOutput(match ($command->name()) {
                'ServiceStatus:nginx' => "LoadState=loaded\nActiveState=active",
                'ServiceStatus:redis-server' => "ActiveState=inactive\nLoadState=loaded",
                default => "LoadState=not-found\nActiveState=inactive",
            });
        });
        $status = array_column((new SystemInfo($executor))->servicesStatus(), 'status', 'serviceName');
        self::assertSame('active', $status['nginx']);
        self::assertSame('inactive', $status['redis-server']);
        self::assertSame('not-installed', $status['docker']);
    }

    public function testServiceControlRejectsUnknownUnitsBeforeExecution(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::never())->method('execute');
        $this->expectException(\InvalidArgumentException::class);
        (new SystemInfo($executor))->restartService('unknown');
    }
}
