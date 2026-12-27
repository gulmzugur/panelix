<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Site;

use App\Module\Account\Service\Accounts;
use App\Module\Site\Service\Provisioning as SiteProvisioning;
use App\Module\Site\Creator\GoDomainCreator;
use App\Module\Site\Creator\NodejsDomainCreator;
use App\Module\Site\Creator\PhpDomainCreator;
use App\Module\Site\Creator\PythonDomainCreator;
use App\Module\Site\Creator\ReverseProxyDomainCreator;
use App\Module\Site\Creator\StaticDomainCreator;
use App\Module\Site\Command\DomainAddNodejsCommand;
use App\Module\Site\Command\DomainAddPhpCommand;
use App\Module\Site\Command\DomainAddPythonCommand;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;

final class RuntimeCommandOptionsTest extends TestCase
{
    public function testRuntimeOptionsCanMergeWithGlobalOptions(): void
    {
        $app = new Application();
        $em = $this->createMock(EntityManagerInterface::class);
        $accounts = new Accounts($em);
        $provisioning = new SiteProvisioning(
            $em,
            $this->createMock(GoDomainCreator::class),
            $this->createMock(NodejsDomainCreator::class),
            $this->createMock(PhpDomainCreator::class),
            $this->createMock(ReverseProxyDomainCreator::class),
            $this->createMock(PythonDomainCreator::class),
            $this->createMock(StaticDomainCreator::class),
            new \App\Module\Panel\Service\RuntimeVersion($this->createMock(\App\Shared\System\CommandExecutor::class), $em),
        );
        foreach ([
            new DomainAddPhpCommand($provisioning, $accounts),
            new DomainAddNodejsCommand($provisioning, $accounts),
            new DomainAddPythonCommand($provisioning, $accounts),
        ] as $command) {
            $command->setApplication($app);
            $command->mergeApplicationDefinition();
            self::assertTrue($command->getDefinition()->hasOption('runtime-version'));
        }
    }
}
