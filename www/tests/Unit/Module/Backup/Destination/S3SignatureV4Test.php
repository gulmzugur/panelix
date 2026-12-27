<?php

namespace App\Tests\Unit\Module\Backup\Destination;

use App\Module\Backup\Service\Destination\S3SignatureV4;
use PHPUnit\Framework\TestCase;

/**
 * İmza, AWS SigV4 spesifikasyonundan bağımsız olarak elle türetilmiş
 * referans değerle doğrulanır (aynı kanonik istek → aynı imza).
 */
class S3SignatureV4Test extends TestCase
{
    public function testSignMatchesReferenceImplementation(): void
    {
        $signed = S3SignatureV4::sign(
            'GET',
            'https://s3.eu-central-1',
            'test-bucket',
            'test/file.txt',
            'eu-central-1',
            'AKIDEXAMPLE',
            'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
            'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
            [],
            [],
            '20260101T000000Z'
        );

        $this->assertSame('https://s3.eu-central-1/test-bucket/test/file.txt', $signed['url']);
        $this->assertSame('s3.eu-central-1', $signed['headers']['host']);
        $this->assertSame('20260101T000000Z', $signed['headers']['x-amz-date']);
        $this->assertSame(
            'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20260101/eu-central-1/s3/aws4_request, '
            . 'SignedHeaders=host;x-amz-content-sha256;x-amz-date, '
            . 'Signature=d67fcc348f247c5898ca38a59a2fc1900d1dd37fcfb9bf7dcc3d8c0d76b3fb04',
            $signed['headers']['Authorization']
        );
    }

    public function testSignWithQueryParameters(): void
    {
        $signed = S3SignatureV4::sign(
            'GET',
            'https://s3.us-east-1.amazonaws.com',
            'bucket',
            '',
            'us-east-1',
            'AKIDEXAMPLE',
            'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
            hash('sha256', ''),
            [],
            ['list-type' => '2', 'prefix' => 'backups/example_', 'max-keys' => '1000'],
            '20260101T000000Z'
        );

        $this->assertSame(
            'https://s3.us-east-1.amazonaws.com/bucket?list-type=2&max-keys=1000&prefix=backups%2Fexample_',
            $signed['url']
        );

        // Sorgu parametreleri SignedHeaders'ı değiştirmez ama imzaya girer
        $this->assertStringContainsString('SignedHeaders=host;x-amz-content-sha256;x-amz-date', $signed['headers']['Authorization']);
    }

    public function testUriEncode(): void
    {
        $this->assertSame('a/b/c', S3SignatureV4::uriEncode('a/b/c', false));
        $this->assertSame('a%2Fb%2Fc', S3SignatureV4::uriEncode('a/b/c', true));
        $this->assertSame('plain-text_1.txt', S3SignatureV4::uriEncode('plain-text_1.txt', false));
        $this->assertSame('file%20name.txt', S3SignatureV4::uriEncode('file name.txt', false));
        $this->assertSame('plus+kept', S3SignatureV4::uriEncode('plus+kept', false));
    }

    public function testInvalidEndpointThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        S3SignatureV4::sign('GET', 'not-a-url', 'bucket', 'key', 'us-east-1', 'a', 'b', hash('sha256', ''));
    }
}
