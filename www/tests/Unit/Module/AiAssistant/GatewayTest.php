<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\AiAssistant;

use App\Module\AiAssistant\Provider\Gateway;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GatewayTest extends TestCase
{
    public function testModels(): void
    {
        $messages = [['role' => 'user', 'content' => 'Hello']];
        $key = 'test-only';
        foreach (Gateway::MODELS as $kind => $model) {
            $url = 'https://api.example.org/v1/chat/completions';
            $model = $model ?: 'company-model';
            $claude = $kind === 'Anthropic';
            $open = in_array($kind, ['OpenAI'], true);
            $target = match ($kind) {
                'OpenAI' => 'https://api.openai.com/v1/responses',
                'Anthropic' => 'https://api.anthropic.com/v1/messages',
                'OpenCode' => 'https://opencode.ai/inference/openai/v1/chat/completions',
                'Custom API' => $url,
                default => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
            };
            $response = new MockResponse(match (true) {
                $open => '{"output":[{"type":"reasoning"},{"content":[{"type":"output_text","text":"ok"}]}]}',
                $claude => '{"content":[{"type":"thinking"},{"type":"text","text":"ok"}]}',
                default => '{"choices":[{"message":{"content":"ok"}}]}',
            });
            $gateway = new Gateway(new MockHttpClient($response), static fn () => '93.184.216.34');
            self::assertSame('ok', $gateway->reply(compact('kind', 'model', 'key', 'url'), $messages));
            self::assertSame('POST', $response->getRequestMethod());
            self::assertSame($target, $response->getRequestUrl());
            $options = $response->getRequestOptions();
            self::assertSame(0, $options['max_redirects']);
            self::assertContains($claude ? 'x-api-key: test-only' : 'Authorization: Bearer test-only', $options['headers']);
            $body = json_decode($options['body'], true);
            self::assertSame($model, $body['model']);
            self::assertSame($messages[0], $body['input'][0] ?? $body['messages'][$claude ? 0 : 1]);
            self::assertStringContainsString('cross-account', $body['system'] ?? $body['instructions'] ?? $body['messages'][0]['content']);
            if ($kind === 'Google AI Studio') {
                self::assertSame('minimal', $body['reasoning_effort']);
            }
            if ($open) {
                self::assertFalse($body['store']);
            }
            if ($kind === 'Custom API') {
                self::assertSame('93.184.216.34', $options['resolve']['api.example.org']);
            }
        }
    }

    public function testUnsafeDestinationsNeverSend(): void
    {
        $client = new MockHttpClient();
        foreach (['http://api.example.com/v1','https://127.0.0.1/v1','https://user@host.example/v1',
            'https://host.example:8080/api','https://host.example/api', 'https://[::1]/api'] as $url) {
            $gateway = new Gateway($client, static fn () => '169.254.169.254');
            try {
                $gateway->reply(['kind' => 'Custom API', 'model' => 'm', 'key' => 'k', 'url' => $url], []);
                self::fail('Unsafe endpoint');
            } catch (\DomainException) {
                self::assertSame(0, $client->getRequestsCount());
            }
        }
    }

    public function testSavedProviderAliasesAndEffort(): void
    {
        foreach (['Codex' => 'OpenAI', 'OpenAI / ChatGPT' => 'OpenAI', 'Google Gemini' => 'Google AI Studio',
            'Antigravity (Gemini API)' => 'Google AI Studio', 'Anthropic / Claude' => 'Anthropic'] as $alias => $name) {
            self::assertSame($name, Gateway::providerName($alias));
            self::assertArrayNotHasKey($alias, Gateway::MODELS);
        }
        foreach (['Codex' => 'gpt-5.2-codex', 'Google Gemini' => 'gemini-3.1-flash-lite'] as $kind => $model) {
            $response = new MockResponse($kind === 'Codex'
                ? '{"output":[{"content":[{"type":"output_text","text":"ok"}]}]}'
                : '{"choices":[{"message":{"content":"ok"}}]}');
            $gateway = new Gateway(new MockHttpClient($response));
            $gateway->reply(compact('kind', 'model') + ['key' => 'k', 'url' => ''], [], 'medium');
            $body = json_decode($response->getRequestOptions()['body'], true);
            self::assertSame('medium', $kind === 'Codex' ? $body['reasoning']['effort'] : $body['reasoning_effort']);
        }

        $this->expectException(\DomainException::class);
        (new Gateway(new MockHttpClient()))->reply(['kind' => 'OpenCode', 'model' => 'm', 'key' => 'k', 'url' => ''], [], 'high');
    }

    public function testTransientGemmaOverloadAndVisibleAnswer(): void
    {
        $client = new MockHttpClient([
            new MockResponse('', ['http_code' => 503]),
            new MockResponse('{"choices":[{"message":{"content":"<thought>hidden</thought>40"}}]}'),
        ]);
        $reply = (new Gateway($client))->reply(['kind' => 'Google AI Studio', 'model' => 'gemma-4-26b-a4b-it',
            'key' => 'test-only', 'url' => ''], [['role' => 'user', 'content' => '17+23?']]);
        self::assertSame('40', $reply);
        self::assertSame(2, $client->getRequestsCount());
    }

    public function testFreeLimitWithRetryAfter(): void
    {
        $response = new MockResponse('{"error":{"type":"FreeUsageLimitError","message":"secret"}}', [
            'http_code' => 429, 'response_headers' => ['Retry-After: 3784'],
        ]);
        $gateway = new Gateway(new MockHttpClient($response));
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('OpenCode ücretsiz kullanım sınırına ulaşıldı. 64 dakika sonra tekrar deneyin.');
        $gateway->reply(['kind' => 'OpenCode', 'model' => Gateway::MODELS['OpenCode'], 'key' => 'secret', 'url' => ''], []);
    }

    public function testUpstreamErrorsStayPrivate(): void
    {
        foreach ([200, 301, 400, 401, 403, 429, 500] as $status) {
            $gateway = new Gateway(new MockHttpClient(new MockResponse('secret', ['http_code' => $status])));
            try {
                $gateway->reply(['kind' => 'Codex', 'key' => 'secret', 'model' => 'm', 'url' => ''], []);
                self::fail('Expected failure');
            } catch (\DomainException $e) {
                self::assertStringNotContainsString('secret', $e->getMessage());
            }
        }
    }
}
