<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Site;

use App\Module\Site\Entity\Domain;
use App\Module\Site\Subdomain\Subdomains;
use Psr\Log\LoggerInterface;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

final class SubdomainsTest extends TestCase
{
    /** @dataProvider invalidSettings */
    public function testRejectsInvalidSettingsBeforeWriting(array $settings, bool $occupied = false): void
    {
        $site = new Domain();
        $site->setDomainName('first.test');
        $commands = $this->createMock(CommandExecutor::class);
        $commands->expects(self::never())->method('execute');
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::never())->method('persist');
        $records = $this->createMock(EntityRepository::class);
        $records->method('count')->willReturn(0);
        $sites = $this->createMock(EntityRepository::class);
        $sites->method('count')->willReturn((int) $occupied);
        $manager->method('getRepository')->willReturnCallback(
            static fn (string $class) => Domain::class === $class ? $sites : $records,
        );

        $service = new Subdomains($commands, $manager, $this->createMock(LoggerInterface::class));
        $this->expectException(\InvalidArgumentException::class);
        $service->create($site, $settings + ['host' => 'blog.first.test']);
    }

    public static function invalidSettings(): iterable
    {
        yield 'unrelated site' => [['host' => 'blog.second.test']];
        yield 'suffix without label boundary' => [['host' => 'blogfirst.test']];
        yield 'site itself' => [['host' => 'first.test']];
        yield 'empty label' => [['host' => 'blog..first.test']];
        yield 'existing site' => [[], true];
        yield 'invalid folder' => [['rootDirectory' => '../other']];
        yield 'unknown type' => [['type' => 'unknown']];
        yield 'missing upstream' => [['type' => 'reverse-proxy']];
        yield 'invalid redirect' => [['type' => 'redirect', 'redirectUrl' => 'file:///tmp/example']];
    }
}
