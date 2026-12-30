<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\AiAssistant;

use App\Module\AiAssistant\Capability\Application\ApplicationInspector;
use App\Module\AiAssistant\Capability\Diagnostics\OperationsReview;
use App\Module\Deploy\Entity\Deployment;
use App\Module\FileManager\Service\Files;
use App\Module\Site\Entity\Domain;
use PHPUnit\Framework\TestCase;

final class DiagnosticsTest extends TestCase
{
    /** @dataProvider projects */
    public function testProjectSignatures(string $project, array $names): void
    {
        $site = new Domain();
        $site->setRootDirectory('app/public');
        $site->setType('php');
        $files = $this->createMock(Files::class);
        $files->expects(self::never())->method('read');
        $files->expects(self::exactly(3))->method('list')->willReturnCallback(
            static function (Domain $target, string $path) use ($names, $site) {
                self::assertSame($site, $target);
                $items = match ($path) {
                    'htdocs/app/public' => ['.env', 'index.php', 'not-for-reports'],
                    'htdocs/app' => $names,
                    'htdocs' => [],
                };
                return array_map(static fn ($name) => ['name' => $name, 'isSymlink' => false, 'isDirectory' => false, 'isFile' => true], $items);
            }
        );
        $report = (new ApplicationInspector($files))->report($site);
        self::assertStringContainsString($project.' olası · htdocs/app', $report);
        self::assertStringContainsString('.env', $report);
        self::assertStringNotContainsString('not-for-reports', $report);
    }

    public static function projects(): iterable
    {
        yield ['WordPress', ['wp-admin', 'wp-includes']];
        yield ['Joomla', ['administrator', 'libraries', 'components']];
        yield ['Drupal', ['core', 'modules', 'sites']];
        yield ['Laravel', ['artisan', 'bootstrap']];
        yield ['Symfony', ['symfony.lock', 'config']];
        yield ['Next.js', ['package.json', 'next.config.mjs']];
        yield ['Nuxt', ['package.json', 'nuxt.config.ts']];
        yield ['Django', ['manage.py']];
    }

    public function testInspectionDoesNotFollowLinksOrExposeExceptionDetails(): void
    {
        $site = new Domain();
        $site->setRootDirectory('web');
        $files = $this->createMock(Files::class);
        $files->method('list')->willReturnCallback(static function ($site, $dir) {
            if ($dir === 'htdocs') {
                throw new \RuntimeException('secret');
            }
            return [['name' => 'manage.py', 'isSymlink' => true]];
        });
        $result = (new ApplicationInspector($files))->report($site);
        self::assertStringNotContainsString('Django', $result);
        self::assertStringNotContainsString('secret', $result);
        self::assertStringContainsString('Tanı eksik', $result);
    }

    public function testReadinessAndFailedRelease(): void
    {
        $site = new Domain();
        $site->setType('nodejs');
        $site->setWebSuspended(true);
        $deployment = new Deployment();
        $deployment->setStatus(Deployment::STATUS_FAILED);
        $deployment->setCommitHash('ab1234567890');
        $deployment->setLog('secret');
        $deployment->setDuration(42);
        $site->addDeployment($deployment);
        $report = OperationsReview::readiness($site);
        self::assertStringContainsString('2 öncelikli', $report);
        self::assertStringContainsString('Supervisor kaydı yok', $report);
        $release = OperationsReview::deploy($site);
        self::assertStringContainsString('ab123456 · 42 sn', $release);
        self::assertStringNotContainsString('secret', $release);
    }
}
