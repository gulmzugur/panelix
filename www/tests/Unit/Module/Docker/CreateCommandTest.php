<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Docker;

use App\Module\Docker\Command\CreateCommand;
use App\Module\Docker\Entity\DockerContainer;
use App\Module\Docker\Service\Containers;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateCommandTest extends TestCase
{
    public function testContainerOptionsAreSeparateFromSymfonyEnvironment(): void
    {
        $containers = $this->createMock(Containers::class);
        $containers->expects(self::once())->method('create')->willReturnCallback(static function (array $options) {
            self::assertSame(['URL' => 'https://example.org/?a=b', 'EMPTY' => ''], $options['env']);
            self::assertSame([8080 => '80'], $options['ports']);
            $container = new DockerContainer(str_repeat('a', 64));
            $container->setName($options['name']);
            return $container;
        });
        $command = new CreateCommand($containers, $this->createMock(EntityManagerInterface::class));
        $app = new Application();
        $app->addCommand($command);
        $tester = new CommandTester($command);
        self::assertSame(0, $tester->execute([
            '--name' => 'example', '--image' => 'example:1', '--ports' => '8080:80',
            '--container-env' => 'URL=https://example.org/?a=b,EMPTY=',
        ]));
    }

    public function testContainerCreationResolvesOnlySiteUuids(): void
    {
        $site = new Domain();
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())->method('findOneBy')->with(['uuid' => $site->uuid()])->willReturn($site);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Domain::class)->willReturn($repository);
        $containers = $this->createMock(Containers::class);
        $container = new DockerContainer(str_repeat('a', 64));
        $container->setName('example');
        $containers->expects(self::once())->method('create')->with(self::anything(), $site)->willReturn($container);
        $tester = new CommandTester(new CreateCommand($containers, $em));
        $options = ['--name' => 'example', '--image' => 'example:1'];

        self::assertSame(1, $tester->execute($options + ['--domain' => '1']));
        self::assertSame(0, $tester->execute($options + ['--domain' => $site->uuid()]));
        self::assertStringContainsString($container->uuid(), $tester->getDisplay());
    }
}
