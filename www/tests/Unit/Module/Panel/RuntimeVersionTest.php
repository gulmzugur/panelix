<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Panel;

use App\Module\Panel\Service\RuntimeVersion;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class RuntimeVersionTest extends TestCase
{
    public function testPythonDiscoveryIncludesManagedAndSystemVersions(): void
    {
        $commands = $this->createMock(CommandExecutor::class);
        $commands->expects(self::once())->method('execute')->willReturnCallback(static function (Command $command): void {
            self::assertStringContainsString('/opt/panelix/runtimes/bin/python3.', $command->command());
            $command->setOutput(implode("\n", [
                '/usr/bin/python3.11',
                '/usr/bin/python3.12',
                '/opt/panelix/runtimes/bin/python3.12',
                '/opt/panelix/runtimes/bin/python3.14',
                '/opt/panelix/runtimes/bin/python3.14-config',
            ]));
        });
        $versions = new RuntimeVersion($commands, $this->createMock(EntityManagerInterface::class));

        self::assertSame(['3.14', '3.12', '3.11'], $versions->installed('python'));
    }
}
