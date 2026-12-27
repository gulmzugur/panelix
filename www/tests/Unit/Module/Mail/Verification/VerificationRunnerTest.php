<?php

namespace App\Tests\Unit\Module\Mail\Verification;

use App\Module\Mail\Service\MailHelperClient;
use App\Module\Mail\Service\Verification\DnsResolver;
use App\Module\Mail\Service\Verification\MailSetupConfig;
use App\Module\Mail\Service\Verification\VerificationContext;
use App\Module\Mail\Service\Verification\VerificationResult;
use App\Module\Mail\Service\Verification\VerificationRunner;
use PHPUnit\Framework\TestCase;

/**
 * Runner kayıt/dağıtım sözleşmesi — ağa çıkan testlerin kendisi burada
 * koşturulmaz (deterministik olmayan); yalnızca registry davranışı test edilir.
 */
class VerificationRunnerTest extends TestCase
{
    private VerificationRunner $runner;

    protected function setUp(): void
    {
        $resolver = new DnsResolver();
        $helper = new MailHelperClient();
        $setupConfig = new MailSetupConfig($helper);

        $this->runner = new VerificationRunner(
            new \App\Module\Mail\Service\Verification\Test\DnsATest($resolver),
            new \App\Module\Mail\Service\Verification\Test\DnsAaaaTest($resolver),
            new \App\Module\Mail\Service\Verification\Test\DnsMxTest($resolver),
            new \App\Module\Mail\Service\Verification\Test\DnsSpfTest($resolver),
            new \App\Module\Mail\Service\Verification\Test\DnsDkimTest($resolver, $helper),
            new \App\Module\Mail\Service\Verification\Test\DnsDmarcTest($resolver),
            new \App\Module\Mail\Service\Verification\Test\DnsPtrTest($resolver),
            new \App\Module\Mail\Service\Verification\Test\PortSmtpTest($setupConfig),
            new \App\Module\Mail\Service\Verification\Test\PortSubmissionTest($setupConfig),
            new \App\Module\Mail\Service\Verification\Test\PortImapsTest($setupConfig)
        );
    }

    public function testRegistersAllTenTests(): void
    {
        $this->assertSame([
            'dns-a', 'dns-aaaa', 'dns-mx', 'dns-spf', 'dns-dkim', 'dns-dmarc', 'dns-ptr',
            'port-smtp', 'port-submission', 'port-imaps',
        ], $this->runner->keys());

        foreach ($this->runner->keys() as $key) {
            $this->assertTrue($this->runner->has($key));
        }
    }

    public function testUnknownKeyReturnsFailedResultNotException(): void
    {
        $context = new VerificationContext('example.com', 'mail.example.com', '203.0.113.10');

        $result = $this->runner->run('does-not-exist', $context);

        $this->assertInstanceOf(VerificationResult::class, $result);
        $this->assertSame(VerificationResult::STATUS_FAILED, $result->status());
        $this->assertStringContainsString('does-not-exist', (string)$result->toArray()['problem']);
    }
}
