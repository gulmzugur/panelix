<?php

namespace App\Tests\Unit\Module\Mail\Verification;

use App\Module\Mail\Service\Verification\VerificationContext;
use PHPUnit\Framework\TestCase;

class VerificationContextTest extends TestCase
{
    public function testMailHostLabelForSubdomain(): void
    {
        $context = new VerificationContext('example.com', 'mail.example.com', '203.0.113.10');

        $this->assertSame('mail', $context->mailHostLabel());
    }

    public function testMailHostLabelForExternalHostname(): void
    {
        $context = new VerificationContext('example.com', 'mx.other-provider.net', '203.0.113.10');

        $this->assertSame('mx.other-provider.net', $context->mailHostLabel());
    }

    public function testReverseDnsName(): void
    {
        $context = new VerificationContext('example.com', 'mail.example.com', '203.0.113.10');

        $this->assertSame('10.113.0.203.in-addr.arpa', $context->reverseDnsName());
    }

    public function testReverseDnsNameForInvalidIp(): void
    {
        $context = new VerificationContext('example.com', 'mail.example.com', 'not-an-ip');

        $this->assertSame('', $context->reverseDnsName());
    }

    public function testInputsAreNormalized(): void
    {
        $context = new VerificationContext('  EXAMPLE.com ', ' MAIL.Example.COM ', '203.0.113.10');

        $this->assertSame('example.com', $context->domain());
        $this->assertSame('mail.example.com', $context->mailHostname());
    }

    public function testSendReceiveAddresses(): void
    {
        $context = new VerificationContext('example.com', 'mail.example.com', '203.0.113.10');

        $this->assertNull($context->fromAddress());

        $context->setFromAddress('probe@example.com');
        $context->setToAddress('postmaster@example.com');

        $this->assertSame('probe@example.com', $context->fromAddress());
        $this->assertSame('postmaster@example.com', $context->toAddress());
    }
}
