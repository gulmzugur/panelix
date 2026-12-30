<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Deploy;

use App\Module\Deploy\Entity\Deployment;
use App\Module\Deploy\Entity\DeploySettings;
use App\Module\Deploy\Git\Deployer;
use App\Module\Deploy\GitHub\GitHubApiClient;
use App\Module\Deploy\GitLab\GitLabApiClient;
use App\Module\Panel\Service\Notifier;
use App\Module\Supervisor\Service\Programs;
use Psr\Log\LoggerInterface;
use App\Shared\System\CommandExecutor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class DeployerTest extends TestCase
{
    public function testDefaultDocumentRootAndRelativeSubdirectory(): void
    {
        $site = new \App\Module\Site\Entity\Domain();
        $site->setUser('px_example');
        $site->setDomainName('example.test');
        $base = $site->userHome().'/htdocs';
        self::assertSame($base, Deployer::documentRoot($site));
        foreach (['', '/', 'app/public/'] as $root) {
            $site->setRootDirectory($root);
            self::assertSame($root === 'app/public/' ? $base.'/app/public' : $base, Deployer::documentRoot($site));
        }
        $site->setRootDirectory('../outside');
        $this->expectException(\InvalidArgumentException::class);
        Deployer::documentRoot($site);
    }

    public function testRevisionKeepsNumericTagsAndCommitReferencesDistinct(): void
    {
        $deployment = new Deployment();
        self::assertNull($deployment->revision());
        $deployment->setCommitHash('abc1234');
        self::assertSame('abc1234', $deployment->revision());
        $deployment->setReleaseTag('0');
        self::assertSame('refs/tags/0', $deployment->revision());
    }

    public function testLatestRevisionUsesOnlyTheConfiguredProvider(): void
    {
        $github = $this->createMock(GitHubApiClient::class);
        $gitlab = $this->createMock(GitLabApiClient::class);
        $github->expects(self::once())->method('latestCommit')->with('https://github.com/team/app', 'stable')
            ->willReturn(['sha' => str_repeat('a', 40)]);
        $github->expects(self::once())->method('latestRelease')->willReturn(['tag_name' => 'v1']);
        $gitlab->expects(self::once())->method('commits')->with('https://gitlab.com/team/app', 'stable', 1)
            ->willReturn([['id' => str_repeat('b', 40)]]);
        $gitlab->expects(self::once())->method('releases')->willReturn([['tag_name' => 'v2']]);
        $deployer = new Deployer(
            $this->createMock(CommandExecutor::class),
            $this->createMock(LoggerInterface::class),
            $this->createMock(EntityManagerInterface::class),
            $github,
            $gitlab,
            $this->createMock(Notifier::class),
            $this->createMock(Programs::class),
        );

        $settings = new DeploySettings();
        $settings->setBranch('stable');
        foreach ([['github', 'a', 'v1'], ['gitlab', 'b', 'v2']] as [$provider, $hash, $tag]) {
            $settings->setProvider($provider);
            $settings->setRepositoryUrl('https://'.$provider.'.com/team/app');
            self::assertFalse($settings->usePanelCredentials());
            $settings->setUsePanelCredentials(true);
            self::assertSame(str_repeat($hash, 40), $deployer->latestCommit($settings));
            self::assertSame($tag, $deployer->latestRelease($settings));
        }

        $settings->setRepositoryUrl('https://gitlab.com/team/other');
        $this->expectException(\DomainException::class);
        $deployer->latestCommit($settings);
    }
}
