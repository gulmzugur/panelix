<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Panel;

use App\Module\Panel\Entity\Config;
use App\Module\Panel\Service\ExternalConnections;
use App\Module\Panel\Service\Settings;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WebhookTest extends TestCase
{
    public function testWebhookSignsPayloadAndRejectsRedirect(): void
    {
        $row = new Config();
        $repo = $this->createMock(EntityRepository::class);
        $row->setConfigKey('integration_webhook');
        $repo->method('findBy')->willReturn([$row]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $http = new MockHttpClient(function ($method, $url, $options) {
            self::assertSame('POST', $method);
            self::assertSame('panel.notification', json_decode($options['body'], true)['event']);
            self::assertStringContainsString('sha256='.hash_hmac('sha256', $options['body'], 'test-signing-key'),
                implode("\n", $options['headers']));
            self::assertSame(0, $options['max_redirects']);
            return new MockResponse('', ['http_code' => 302]);
        });
        $connections = new ExternalConnections($em, new Settings($em), $http, 'test');
        $connections->configure('webhook', 'test', 'https://8.8.8.8/hook', 'test-signing-key');
        self::assertFalse($connections->webhook('hello', 'text', 'test'));
        self::assertSame(1, $http->getRequestsCount());
    }
}
