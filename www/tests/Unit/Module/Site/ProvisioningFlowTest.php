<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Site;

use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\Verification\Test\DnsATest;
use App\Module\Mail\Service\Verification\Test\DnsAaaaTest;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Site\Entity\Domain;
use App\Module\Site\Entity\Subdomain;
use App\Module\Site\Service\RuntimeConfig;
use App\Module\Ssl\Service\SiteDns;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class ProvisioningFlowTest extends TestCase
{
    public function testDnsLookupsUseTheMailFqdnInsteadOfTheDisplayLabel(): void
    {
        $resolver = $this->createMock(DnsResolver::class);
        $resolver->expects(self::once())->method('aRecords')->with('mx.example.org')->willReturn(['192.0.2.1']);
        $resolver->expects(self::once())->method('aaaaRecords')->with('mx.example.org')->willReturn([]);
        $context = new VerificationContext('example.org', 'mx.example.org', '192.0.2.1', '');
        self::assertSame('mx', $context->mailHostLabel());
        self::assertSame('verified', (new DnsATest($resolver))->run($context)->status());
        self::assertSame('verified', (new DnsAaaaTest($resolver))->run($context)->status());
    }

    public function testAutomaticCertificateNamesStayInsideTheSelectedSite(): void
    {
        $site = new Domain();
        $site->setDomainName('site.test');
        foreach (['shop.site.test', 'www.site.test', 'alien.test', 'inactive.site.test'] as $host) {
            $child = new Subdomain();
            $child->setHost($host);
            $child->setActive($host !== 'inactive.site.test');
            $site->addSubdomain($child);
        }
        self::assertSame(['site.test', 'www.site.test', 'shop.site.test'], SiteDns::names($site));
    }

    public function testGoVersionMustBeInstalledAndIsSavedPerSite(): void
    {
        $site = new Domain();
        $site->setType('go');
        $fields = new InputBag(['root' => '/', 'service' => 'panelix-demo', 'port' => 25467,
            'version' => '1.26', 'binary' => 'demo', 'package' => '.', 'restart' => 'always', 'cgo' => '0']);
        $data = RuntimeConfig::parse($site, $fields, ['1.26', '1.27']);
        RuntimeConfig::apply($site, $data);
        self::assertSame('1.26', $site->runtimeOptions()['version']);
        $this->expectException(\InvalidArgumentException::class);
        RuntimeConfig::parse($site, $fields, ['1.27']);
    }
}
