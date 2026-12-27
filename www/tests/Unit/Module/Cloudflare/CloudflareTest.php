<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Cloudflare;

use App\Module\Cloudflare\Entity\CloudflareZone;
use App\Module\Cloudflare\Service\Cloudflare;
use App\Module\Cloudflare\Service\Zones;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CloudflareTest extends TestCase
{
    public function testDnsPagesAndProxyPatch(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertSame(0, $options['max_redirects']);
            if ($method === 'PATCH') {
                self::assertStringEndsWith('/zones/zone/dns_records/one', $url);
                self::assertSame(['proxied' => true], json_decode($options['body'], true));

                return new MockResponse('{"success":true}');
            }
            self::assertSame('GET', $method);
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            $page = (int) $query['page'];
            self::assertContains($page, [1, 2]);

            return new MockResponse(json_encode([
                'success' => true, 'result' => [['id' => $page]],
                'result_info' => ['page' => $page, 'total_pages' => 2],
            ]));
        });
        $client = $this->client($http);
        self::assertSame([1, 2], array_column($client->listDnsRecords('zone'), 'id'));
        $client->toggleDnsRecordProxy('zone', 'one', true);
        self::assertSame(3, $http->getRequestsCount());
    }

    public function testRejectedChangesDoNotOverwriteLocalState(): void
    {
        $client = $this->client(new MockHttpClient([
            new MockResponse('{"success":true}'),
            new MockResponse('{"success":false,"errors":[{"message":"private"}]}'),
        ]));
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('flush');
        $zone = new CloudflareZone();
        $zone->setZoneId('zone');
        try {
            (new Zones($client, $manager))->update($zone, ['sslMode' => 'strict', 'developmentMode' => '1']);
            self::fail('Cloudflare rejected the second setting.');
        } catch (\RuntimeException $error) {
            self::assertStringNotContainsString('private', $error->getMessage());
            self::assertSame('strict', $zone->sslMode());
            self::assertFalse($zone->developmentMode());
        }
    }

    public function testSettingsAreValidatedBeforeAnyWrites(): void
    {
        $client = $this->createMock(Cloudflare::class);
        $client->expects(self::never())->method('zoneSetting');
        $zones = new Zones($client, $this->createMock(EntityManagerInterface::class));
        $this->expectException(\InvalidArgumentException::class);
        $zones->update(new CloudflareZone(), ['sslMode' => 'full', 'cacheLevel' => 'invalid']);
    }

    public function testUnavailableSettingsDoNotSupplyDefaults(): void
    {
        $client = $this->client(new MockHttpClient([
            new MockResponse('{"success":true,"result":{"value":"strict"}}'),
            new MockResponse('{"success":false,"result":{"value":"on"}}'),
            new MockResponse('denied', ['http_code' => 403]),
        ]));
        self::assertSame(['ssl' => 'strict'], $client->zoneSettings('zone', ['ssl', 'always_use_https', 'browser_check']));
    }

    public function testMxPriorityAndProxiedTtlAreSentToCloudflare(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            $payload = json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR);
            if ($method === 'PATCH') {
                self::assertStringEndsWith('/zones/zone/dns_records/mail', $url);
                self::assertSame(25, $payload['priority']);
                self::assertSame(300, $payload['ttl']);
            } else {
                self::assertSame('POST', $method);
                self::assertSame(1, $payload['ttl']);
                self::assertArrayNotHasKey('priority', $payload);
            }

            return new MockResponse('{"success":true}');
        });
        $client = $this->client($http);
        $client->saveDnsRecord('zone', 'mail', 'MX', 'example.test', 'mail.example.test', 300, false, 25);
        $client->saveDnsRecord('zone', null, 'A', 'example.test', '192.0.2.3', 300, true, 10);
        self::assertSame(2, $http->getRequestsCount());
    }

    public function testZoneLookupRequiresTheExactName(): void
    {
        $client = $this->client(new MockHttpClient(new MockResponse(json_encode([
            'success' => true, 'result' => [['name' => 'other.test', 'id' => str_repeat('a', 32)]],
        ]))));
        self::assertNull($client->zone('example.test'));
    }

    public function testAnalyticsUsesUtcAndDoesNotSumUniqueVisitorsAcrossHours(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertSame('POST', $method);
            self::assertStringEndsWith('/graphql', $url);
            $body = json_decode($options['body'], true);
            self::assertSame('2026-01-01T00:00:00Z', $body['variables']['start']);
            self::assertSame('zone', $body['variables']['zone']);
            $zone = [
                'totals' => [[
                    'sum' => ['requests' => 7, 'cachedRequests' => 2, 'bytes' => 1000, 'threats' => 0],
                    'uniq' => ['uniques' => 3],
                ]],
                'series' => [
                    ['dimensions' => ['datetime' => '2026-01-01T00:00:00Z'], 'sum' => ['requests' => 4, 'cachedRequests' => 2]],
                    ['dimensions' => ['datetime' => '2026-01-01T01:00:00Z'], 'sum' => ['requests' => 3, 'cachedRequests' => 0]],
                ],
            ];

            return new MockResponse(json_encode(['data' => ['viewer' => ['zones' => [$zone]]]]));
        });
        $start = new \DateTimeImmutable('2026-01-01T03:00:00+03:00');
        $result = $this->client($http)->analytics('zone', $start, $start->modify('+2 hours'));
        self::assertSame(3, $result['totals']['uniques']);
        self::assertSame(1000, $result['totals']['bandwidth']);
        self::assertSame([4, 3], array_column($result['timeseries'], 'requests'));
    }

    public function testGraphqlErrorsAreNotTreatedAsZeroTraffic(): void
    {
        $client = $this->client(new MockHttpClient(new MockResponse('{"errors":[{"message":"unavailable"}],"data":{}}')));
        self::assertSame([], $client->analytics('zone', new \DateTimeImmutable('-1 day'), new \DateTimeImmutable()));
    }

    private function client(MockHttpClient $http): Cloudflare
    {
        $client = $this->getMockBuilder(Cloudflare::class)
            ->setConstructorArgs([$http, $this->createMock(EntityManagerInterface::class)])
            ->onlyMethods(['token'])->getMock();
        $client->method('token')->willReturn('test-token');

        return $client;
    }
}
