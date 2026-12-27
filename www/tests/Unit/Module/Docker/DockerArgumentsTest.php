<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Docker;

use App\Module\Docker\Service\Docker;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use PHPUnit\Framework\TestCase;

final class DockerArgumentsTest extends TestCase
{
    public function testDockerArgumentsPreserveQuotedValues(): void
    {
        $executor = $this->createMock(CommandExecutor::class);
        $calls = [];
        $executor->expects(self::exactly(2))->method('execute')->willReturnCallback(
            static function (Command $command) use (&$calls): void {
                $calls[] = $command->command();
            }
        );
        $docker = new Docker($executor);
        $docker->createContainer(['name' => 'demo', 'image' => 'example:1', 'command' => 'echo "hello world"']);
        $docker->deleteImage('123456789abc');
        self::assertStringEndsWith('-- '.escapeshellarg('example:1').' '.escapeshellarg('echo').' '.escapeshellarg('hello world'), $calls[0]);
        self::assertSame('/usr/bin/docker image rm -- '.escapeshellarg('123456789abc'), $calls[1]);
    }
}
