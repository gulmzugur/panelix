<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Site;

use App\Module\Deploy\Entity\DeploySettings;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Entity\PythonSettings;
use App\Module\Site\Service\RuntimeInfo;
use PHPUnit\Framework\TestCase;

final class RuntimeInfoTest extends TestCase
{
    public function testRuntimeValuesComeFromSiteAndDeployment(): void
    {
        $domain = new Domain();
        $domain->setType('go');
        $deployment = new DeploySettings();
        $deployment->setEnvVars("CGO_ENABLED=0\nNODE_ENV=production\nUNRELATED=private-value");
        $domain->setDeploySettings($deployment);
        $values = RuntimeInfo::fields($domain, null);
        self::assertSame('panelix-app', $values['binary']);
        self::assertSame('.', $values['package']);
        self::assertSame('0', $values['cgo']);

        $domain->setType('nodejs');
        $deployment->setBuildCommand('pnpm install');
        $values = RuntimeInfo::fields($domain, null);
        self::assertSame('production', $values['nodeEnv']);
        self::assertSame('pnpm', $values['manager']);
        self::assertStringNotContainsString('private-value', json_encode($values, JSON_THROW_ON_ERROR));

        $domain->setType('python');
        $python = new PythonSettings();
        $python->setStartCommand('.venv/bin/gunicorn -w 4 api:app');
        $domain->setPythonSettings($python);
        $deployment->setBuildCommand('pip install -r live.txt');
        $values = RuntimeInfo::fields($domain, null);
        self::assertSame('gunicorn', $values['interface']);
        self::assertSame('4', $values['workers']);
        self::assertSame('.venv', $values['venv']);
        self::assertSame('live.txt', $values['requirements']);
    }

    public function testNginxValuesDoNotExposeOtherDirectives(): void
    {
        $site = new Domain();
        $site->setType('reverse-proxy');
        $values = RuntimeInfo::fields($site, 'proxy_read_timeout 2m; proxy_set_header Upgrade $http_upgrade;
            proxy_set_header Connection "upgrade"; proxy_set_header Host $host; proxy_set_header Other private-value;');
        self::assertSame(120, $values['timeout']);
        self::assertTrue($values['websocket']);
        self::assertSame('$host', $values['host']);
        self::assertStringNotContainsString('private-value', json_encode($values, JSON_THROW_ON_ERROR));
        $site->setType('static');
        $values = RuntimeInfo::fields($site, 'index app.html; expires 2h; try_files $uri /index.html;');
        self::assertSame('app.html', $values['index']);
        self::assertTrue($values['spa']);
        self::assertSame('2h', $values['expires']);
        self::assertArrayNotHasKey('expires', RuntimeInfo::fields($site, null));
    }
}
