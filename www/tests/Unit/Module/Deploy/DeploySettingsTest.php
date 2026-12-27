<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Deploy;

use PHPUnit\Framework\TestCase;

final class DeploySettingsTest extends TestCase
{
    public function testPanelCredentialsAreScopedToTheApprovedProviderAndRepository(): void
    {
        $settings = new \App\Module\Deploy\Entity\DeploySettings();
        $settings->setProvider('github');
        $settings->setRepositoryUrl('https://github.com/test/project.git');
        self::assertFalse($settings->usePanelCredentials());
        $settings->setUsePanelCredentials(true);
        self::assertTrue($settings->usePanelCredentials());
        $settings->setRepositoryUrl('https://github.com/test/other.git');
        self::assertFalse($settings->usePanelCredentials());
        foreach (['http://github.com/test/project', 'https://github.com.example.com/a/b', 'https://gitlab.com/a/b',
                  'https://github.com/a/../b', 'git@github.com:test/project.git'] as $invalid) {
            $settings->setRepositoryUrl($invalid);
            self::assertFalse($settings->supportsPanelCredentials());
        }
        $this->expectException(\InvalidArgumentException::class);
        $settings->setUsePanelCredentials(true);
    }
}
