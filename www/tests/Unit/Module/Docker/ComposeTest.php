<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Docker;

use App\Module\Docker\Entity\DockerComposeProject;
use App\Module\Docker\Service\Compose;
use App\Module\Docker\Service\Docker;
use App\Module\Panel\Service\EventQueue;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class ComposeTest extends TestCase
{
    protected function tearDown(): void
    {
        EventQueue::clear();
    }

    /** @dataProvider paths */
    public function testOnlyTheManagedFileIsRemoved(string $file, bool $managed): void
    {
        $project = new DockerComposeProject();
        $project->setName('demo');
        $project->setComposeFile($file);
        $docker = $this->createMock(Docker::class);
        $docker->expects(self::once())->method('compose')->with($file, 'down', 'demo')->willReturn('');
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::exactly($managed ? 1 : 0))->method('execute')->with(
            self::callback(static fn (DeleteFileCommand $command): bool => $command->file() === $file),
            10,
        );
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('remove')->with($project);
        $manager->expects(self::once())->method('flush');

        (new Compose($docker, $executor, $manager))->delete($project);
        self::assertSame($project->uuid(), EventQueue::queuedEvents()[0]['payload']['uuid']);
    }

    public static function paths(): iterable
    {
        yield ['/opt/panelix/compose/demo/docker-compose.yml', true];
        yield ['/opt/panelix/compose/other/docker-compose.yml', false];
        yield ['/tmp/imported.yml', false];
    }

    public function testFailedShutdownKeepsTheFileAndRecord(): void
    {
        $project = new DockerComposeProject();
        $project->setName('demo');
        $project->setComposeFile('/opt/panelix/compose/demo/docker-compose.yml');
        $docker = $this->createMock(Docker::class);
        $docker->method('compose')->willThrowException(new \RuntimeException('Offline'));
        $executor = $this->createMock(CommandExecutor::class);
        $executor->expects(self::never())->method('execute');
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::never())->method('remove');
        $this->expectException(\RuntimeException::class);
        (new Compose($docker, $executor, $manager))->delete($project);
    }
}
