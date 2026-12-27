<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Cloudflare;

use App\Module\Cloudflare\Service\Cloudflare;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CloudflareConnectionTest extends TestCase
{
    public function testCloudflareFirstConnectionUrlPurgeAndRejectedReplacement(): void
    {
        $row = null;
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findBy')->willReturnCallback(static function ($criteria) use (&$rows) {
            return array_intersect_key($rows, array_flip($criteria['configKey']));
        });
        $repo->method('findOneBy')->willReturnCallback(static function () use (&$row) {
            return $row;
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $em->expects(self::once())->method('persist')->willReturnCallback(static function ($config) use (&$row) {
            $row = $config;
        });
        $em->expects(self::once())->method('flush');
        $http = new MockHttpClient(function ($method, $url, $options) {
            $auth = $options['normalized_headers']['authorization'][0] ?? '';
            if ($method === 'GET') {
                self::assertSame(Cloudflare::API_BASE_URL.'/user/tokens/verify', $url);
                self::assertArrayNotHasKey('body', $options);
                self::assertContains($auth, ['Authorization: Bearer first-key', 'Authorization: Bearer disabled-key']);
                $status = str_ends_with($auth, 'first-key') ? 'active' : 'disabled';

                return new MockResponse(json_encode(['success' => true, 'result' => ['status' => $status]]));
            }
            self::assertSame('POST', $method);
            self::assertSame(Cloudflare::API_BASE_URL.'/zones/zoneid/purge_cache', $url);
            self::assertSame('Authorization: Bearer first-key', $auth);
            self::assertSame(['files' => ['https://first.test/asset']], json_decode($options['body'], true));

            return new MockResponse('{"success":true}');
        });
        $client = new Cloudflare($http, $em);
        self::assertFalse($client->connected());
        $client->connect('first-key');
        self::assertNotSame('first-key', $row->configValue());
        try {
            $client->connect('disabled-key');
            self::fail('A disabled token was saved.');
        } catch (\RuntimeException) {
            self::assertSame('first-key', $client->token());
        }
        $client->purgeCache('zoneid', false, ['https://first.test/asset']);
        self::assertSame(3, $http->getRequestsCount());
    }

    public function testPurgeOnlyAllowsSelectedZone(): void
    {
        $url = 'https://cdn.first.test/file.png?width=1';
        self::assertSame([$url], Cloudflare::purgeUrls('first.test', $url."\n".$url));
        $this->expectException(\InvalidArgumentException::class);
        Cloudflare::purgeUrls('first.test', $url."\nhttps://notfirst.test/file");
    }
}
