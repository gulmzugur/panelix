<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Docker;

use App\Module\Docker\Entity\DockerContainer;
use App\Module\Docker\Service\Containers;
use App\Module\Docker\Service\Docker;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class DockerTest extends TestCase
{
    public function testInventoryDistinguishesErrorsFromAnEmptyServer(): void
    {
        $id = str_repeat('a', 64);
        $responses = ["$id|web|demo|Up 1 minute||running|front,back|data\n", '', 'partial', null];
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::exactly(4))->method('execute')->willReturnCallback(
            static function (Command $command) use (&$responses): void {
                self::assertStringContainsString('ps -a --no-trunc', $command->command());
                $response = array_shift($responses);
                if ($response === null) {
                    throw new \RuntimeException('Offline');
                }
                $command->setOutput($response);
            }
        );

        $docker = new Docker($executor);
        $rows = $docker->listContainers();
        self::assertSame($id, $rows[0]['id']);
        self::assertSame(['front', 'back'], $rows[0]['networks']);
        self::assertSame([], $docker->listContainers());
        self::assertNull($docker->listContainers());
        self::assertNull($docker->listContainers());
    }

    public function testReusedNameDoesNotTakeOverTheOriginalRecord(): void
    {
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::exactly(2))->method('flush');
        $containers = new Containers($this->createMock(Docker::class), $manager);
        $record = new DockerContainer(str_repeat('a', 64));
        $record->setName('web');
        $containers->sync([$record], [str_repeat('b', 64) => ['name' => 'web', 'state' => 'running']]);
        self::assertSame('missing', $record->status());
        $live = [$record->containerId() => ['name' => 'renamed', 'state' => 'paused']];
        $containers->sync([$record], $live);
        $containers->sync([$record], $live);
        self::assertSame('paused', $record->status());
    }

    public function testRegistrationFailureRemovesOnlyTheNewContainer(): void
    {
        $id = str_repeat('b', 64);
        $docker = $this->createMock(Docker::class);
        $docker->method('available')->willReturn(true);
        $docker->expects(self::once())->method('createContainer')->willReturn($id);
        $docker->expects(self::once())->method('deleteContainer')->with($id);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getRepository')->willReturn($this->createMock(\Doctrine\ORM\EntityRepository::class));
        $manager->expects(self::once())->method('flush')->willThrowException(new \RuntimeException('Registration failed'));

        $this->expectExceptionMessage('Registration failed');
        (new Containers($docker, $manager))->create(['name' => 'demo', 'image' => 'demo:1']);
    }

    public function testShortEngineIdIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new DockerContainer('123456789abc');
    }

    public function testDuplicateMappingsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Containers::pairs("8080:80\n8080:81");
    }
}
