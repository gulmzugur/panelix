<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Monitoring;

use App\Module\Monitoring\Service\SpeedTest;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class SpeedMeasurementTest extends TestCase
{
    public function testFailedUploadPreservesLastMeasurement(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::exactly(2))->method('execute')->willReturnCallback(static function (Command $command): void {
            $command->setOutput(str_contains($command->command(), 'speed_download') ? '125000' : '0');
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');

        $this->expectException(\RuntimeException::class);
        (new SpeedTest($executor, $em))->run();
    }

    public function testTransferRatesUseBitsAndBoundTheUpload(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::exactly(2))->method('execute')->willReturnCallback(static function (Command $command): void {
            if ('SpeedTestUpload' === $command->name()) {
                self::assertStringContainsString('head -c 1000000', $command->command());
                $command->setOutput('250000');
            } else {
                $command->setOutput('1250000');
            }
        });
        $result = (new SpeedTest($executor))->run();
        self::assertSame(10000000, $result['downloadBps']);
        self::assertSame(2.0, $result['uploadMbps']);
    }
}
