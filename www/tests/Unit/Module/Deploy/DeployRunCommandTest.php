<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Deploy;

use App\Module\Account\Service\Accounts;
use App\Module\Deploy\Command\DeployRunCommand;
use App\Module\Deploy\Entity\Deployment;
use App\Module\Deploy\Git\Deployer;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class DeployRunCommandTest extends TestCase
{
    public function testDeploymentCommandReportsThePublicUuid(): void
    {
        $site = new Domain();
        $deployment = new Deployment();
        $deployment->setStatus(Deployment::STATUS_SUCCESSFUL);
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findOneBy')->with(['domainName' => 'site.test'])->willReturn($site);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getRepository')->with(Domain::class)->willReturn($repository);
        $deployer = $this->createMock(Deployer::class);
        $deployer->expects(self::once())->method('deploy')->with($site, 'manual')->willReturn($deployment);
        $run = new CommandTester(new DeployRunCommand($manager, $deployer, new Accounts($manager)));
        self::assertSame(0, $run->execute(['--domain' => 'site.test']));
        self::assertSame('Dağıtım '.$deployment->uuid().': successful', trim($run->getDisplay()));
    }
}
