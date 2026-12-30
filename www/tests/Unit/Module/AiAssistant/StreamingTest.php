<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\AiAssistant;

use App\Module\AiAssistant\Provider\Gateway;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class StreamingTest extends TestCase
{
    public function testProvidersAndSplitUtf8(): void
    {
        $text = 'Yönlendirmeyi ve sertifikanızı kontrol edin.';
        foreach (['OpenAI', 'Anthropic', 'Google AI Studio', 'OpenCode'] as $kind) {
            $event = match ($kind) {
                'OpenAI' => ['type' => 'response.output_text.delta', 'delta' => $text],
                'Anthropic' => ['type' => 'content_block_delta', 'delta' => ['text' => $text]],
                default => ['choices' => [['delta' => ['content' => $text]]]],
            };
            $end = match ($kind) {
                'OpenAI' => '{"type":"response.completed"}',
                'Anthropic' => '{"type":"message_stop"}',
                default => '[DONE]',
            };
            $data = 'data: '.json_encode($event, JSON_UNESCAPED_UNICODE)."\r\n\r\ndata: $end\n\n";
            $response = new MockResponse(str_split($data, 3), ['response_headers' => ['content-type: text/event-stream; charset=utf-8']]);
            $gateway = new Gateway(new MockHttpClient($response));
            $output = '';
            $answer = $gateway->reply(['kind' => $kind, 'key' => 'k', 'model' => 'm', 'url' => ''], [], '', static function ($part) use (&$output) {
                $output .= $part;
            });
            self::assertSame($text, $answer);
            self::assertNotEmpty($output);
            self::assertStringStartsWith($output, $answer);
            self::assertTrue(json_decode($response->getRequestOptions()['body'], true)['stream']);
        }
    }

    public function testInterruptedStreamDoesNotReturnPartialAnswer(): void
    {
        $response = new MockResponse("data: {\"choices\":[{\"delta\":{\"content\":\"partial\"}}]}\n\n",
            ['response_headers' => ['content-type: text/event-stream']]);
        $gateway = new Gateway(new MockHttpClient($response));
        $this->expectException(\DomainException::class);
        $gateway->reply(['kind' => 'OpenCode', 'key' => 'k', 'model' => 'm', 'url' => ''], [], '', static fn () => null);
    }
}
