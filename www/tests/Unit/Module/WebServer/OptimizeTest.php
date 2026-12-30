<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\WebServer;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Command\NginxConfigTestCommand;
use App\Module\WebServer\Nginx\Renderer;
use App\Module\WebServer\Nginx\Vhosts;
use App\Shared\System\Command;
use App\Shared\System\Command\CatFileCommand;
use App\Shared\System\Command\WriteFileCommand;
use App\Shared\System\CommandExecutor;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class OptimizeTest extends TestCase
{
    private Domain $site;
    private Vhosts $hosts;
    private string $content;

    protected function setUp(): void
    {
        $owner = new Account();
        $owner->setName('Example');
        $this->site = new Domain();
        $this->site->setAccount($owner);
        $this->site->setDomainName('example.org');
        $this->site->setVhostTemplate('static');
        $this->site->setType(Domain::TYPE_STATIC);
        $renderer = new Renderer(dirname(__DIR__, 5).'/data/nginx/templates');
        $this->content = $renderer->render($this->site);
        $executor = $this->createMock(CommandExecutor::class);
        $executor->method('execute')->willReturnCallback(function (Command $command): void {
            if ($command instanceof CatFileCommand) {
                $command->setOutput(trim($this->content));
            } elseif ($command instanceof WriteFileCommand) {
                $this->content = $command->content();
            } elseif ($command instanceof NginxConfigTestCommand) {
                $command->setOutput('syntax is ok, test is successful');
            }
        });
        $this->hosts = new Vhosts($executor, new NullLogger(), $renderer);
    }

    public function testRepeatedOptimization(): void
    {
        $this->hosts->optimize($this->site, static fn () => null);
        self::assertTrue($this->site->gzipEnabled());
        self::assertStringContainsString('gzip on;', $this->content);
        $this->hosts->optimize($this->site, static fn () => self::fail('Repeated write'));
        self::assertSame(1, substr_count($this->content, 'gzip on;'));
    }

    public function testCustomConfiguration(): void
    {
        $this->content .= "\n# local override";
        $this->expectException(\DomainException::class);
        $this->hosts->optimize($this->site, static fn () => self::fail('Custom configuration overwritten'));
    }

    public function testFailedCommit(): void
    {
        try {
            $this->hosts->optimize($this->site, static fn () => throw new \RuntimeException('commit'));
            self::fail('Commit failure ignored');
        } catch (\RuntimeException $error) {
            self::assertSame('commit', $error->getMessage());
            self::assertFalse($this->site->gzipEnabled());
        }
    }
}
