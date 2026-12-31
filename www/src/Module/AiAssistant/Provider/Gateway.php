<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Provider;

use App\Module\AiAssistant\Capability\Diagnostics\SiteReview;
use Symfony\Component\HttpClient\CurlHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class Gateway
{
    public const MODELS = [
        'OpenAI' => 'gpt-4.1-mini',
        'Anthropic' => 'claude-sonnet-4-6',
        'Google AI Studio' => 'gemma-4-26b-a4b-it',
        'OpenCode' => 'deepseek-v4.1-flash-free',
        'Custom API' => '',
    ];

    // Preserve the original kind in storage because it is part of the encryption context.
    public static function providerName(string $kind): string
    {
        return match ($kind) {
            'OpenAI / ChatGPT', 'Codex' => 'OpenAI',
            'Anthropic / Claude' => 'Anthropic',
            'Google Gemini', 'Antigravity (Gemini API)' => 'Google AI Studio',
            default => $kind,
        };
    }

    public static function supportsEffort(string $kind, string $model): bool
    {
        return match (self::providerName($kind)) {
            'OpenAI' => in_array($model, ['gpt-5', 'gpt-5-mini', 'gpt-5.1', 'gpt-5.2', 'gpt-5.2-codex', 'o3', 'o4-mini'], true),
            'Google AI Studio' => in_array($model, ['gemini-2.5-flash', 'gemini-3.1-flash-lite', 'gemini-helium'], true),
            default => false,
        };
    }

    public function __construct(private readonly HttpClientInterface $client, private readonly ?\Closure $resolve = null)
    {
    }

    public static function production(): self
    {
        // Isolate user-supplied credentials from panel HTTP logging and profiling.
        return new self(new CurlHttpClient());
    }

    public function validate(string $kind, string $model, #[\SensitiveParameter] string $key, string $url): void
    {
        if (!isset(self::MODELS[self::providerName($kind)]) || !preg_match('#^[\w.:/-]{1,150}$#D', $model)
            || !preg_match('/^[!-~]{1,4096}$/D', $key)) {
            throw new \DomainException('Sağlayıcı, model veya API anahtarı geçersiz.');
        }
        if ($kind === 'Custom API' && (!preg_match('#^https://([a-z0-9.-]+\.[a-z]{2,63})/[a-zA-Z0-9._~/-]+$#D', $url, $m)
            || !filter_var($m[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))) {
            throw new \DomainException('Tam HTTPS adresi girin. Port ve sorgu parametrelerine izin verilmez.');
        }
    }

    public function reply(#[\SensitiveParameter] array $provider, #[\SensitiveParameter] array $messages, string $effort = '', ?callable $emit = null, ?array &$usage = null): string
    {
        ['kind' => $kind, 'key' => $key, 'model' => $model, 'url' => $url] = $provider;
        $kind = self::providerName($kind);
        if ($effort !== '' && (!self::supportsEffort($kind, $model) || !in_array($effort, ['low', 'medium', 'high'], true))) {
            throw new \DomainException('Bu model seçilen düşünme düzeyini desteklemiyor.');
        }
        $this->validate($kind, $model, $key, $url);
        $system = PanelPrompt::INSTRUCTIONS."\n".SiteReview::instructions();
        $headers = ['Authorization' => 'Bearer '.$key];
        $options = [];
        if ($kind === 'Anthropic') {
            $url = 'https://api.anthropic.com/v1/messages';
            $headers = ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'];
            $body = compact('model', 'system', 'messages') + ['max_tokens' => 2048];
        } elseif ($kind === 'OpenAI') {
            $url = 'https://api.openai.com/v1/responses';
            $body = compact('model') + ['instructions' => $system, 'input' => $messages, 'store' => false, 'max_output_tokens' => 4096];
        } else {
            if ($kind === 'Custom API') {
                $host = parse_url($url, PHP_URL_HOST);
                $ip = $this->resolve ? ($this->resolve)($host) : gethostbyname($host);
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)
                    || (int) explode('.', $ip)[0] >= 224 || $ip === '168.63.129.16') {
                    throw new \DomainException('API adresi herkese açık bir IPv4 adresine çözümlenemedi.');
                }
                $options['resolve'] = [$host => $ip];
            } else {
                $url = $kind === 'OpenCode' ? 'https://opencode.ai/inference/openai/v1/chat/completions'
                    : 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions';
            }
            array_unshift($messages, ['role' => 'system', 'content' => $system]);
            $body = compact('model', 'messages') + ['max_tokens' => 2048];
            if ($kind === 'Google AI Studio' && str_starts_with($model, 'gemma-4-')) {
                $body['reasoning_effort'] = 'minimal';
            }
        }

        if ($effort !== '') {
            if ($kind === 'OpenAI') {
                $body['reasoning'] = ['effort' => $effort];
            } else {
                $body['reasoning_effort'] = $effort;
            }
        }

        if ($emit && $kind !== 'Custom API') {
            $body['stream'] = true;
            if ($kind === 'OpenCode' || $kind === 'Google AI Studio') {
                $body['stream_options'] = ['include_usage' => true];
            }
        }
        try {
            $request = fn () => $this->client->request('POST', $url, $options + [
                'headers' => $headers, 'json' => $body, 'no_proxy' => '*', 'max_redirects' => 0,
                'timeout' => 25, 'max_duration' => 45, 'buffer' => false,
            ]);
            $response = $request();
            $status = $response->getStatusCode();
            if ($usage === null && $status === 503 && ($body['reasoning_effort'] ?? '') === 'minimal') {
                $response->cancel();
                usleep(random_int(1500000, 2500000));
                $response = $request();
                $status = $response->getStatusCode();
            }
            $retry = $response->getHeaders(false)['retry-after'][0] ?? '';
            $raw = '';
            if ($status === 200) {
                $mime = $response->getHeaders(false)['content-type'][0] ?? '';
                if ($emit && str_contains($mime, 'text/event-stream')) {
                    return $this->readStream($response, $emit, $usage);
                }
                foreach ($this->client->stream($response) as $chunk) {
                    $raw .= $chunk->getContent();
                    if (strlen($raw) > 1048576) {
                        $response->cancel();
                        throw new \LengthException();
                    }
                }
            } else {
                if ($status === 429 && $kind === 'OpenCode' && str_ends_with($model, '-free')) {
                    foreach ($this->client->stream($response) as $chunk) {
                        $raw .= $chunk->getContent();
                        if (strlen($raw) > 8192) {
                            break;
                        }
                    }
                }
                $response->cancel();
            }
        } catch (\Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface) {
            throw new \DomainException('Bağlantı kesildi veya sağlayıcı zaman aşımına uğradı.', 504);
        } catch (\Throwable) {
            throw new \DomainException('Sağlayıcı yanıtı eksik, geçersiz veya çok büyük.');
        }
        if ($status === 429 && (json_decode($raw, true)['error']['type'] ?? '') === 'FreeUsageLimitError') {
            $minutes = ctype_digit($retry) ? (int) ceil((int) $retry / 60) : 0;
            throw new \DomainException($minutes > 0
                ? sprintf('OpenCode ücretsiz kullanım sınırına ulaşıldı. %d dakika sonra tekrar deneyin.', $minutes)
                : 'OpenCode ücretsiz kullanım sınırına ulaşıldı. Daha sonra tekrar deneyin.', 429);
        }
        if ($status !== 200) {
            throw new \DomainException(match ($status) {
                401, 403 => 'API anahtarını ve model izinlerini kontrol edin.',
                502, 503, 504 => 'Sağlayıcı şu anda yoğun veya geçici olarak erişilemiyor. Biraz sonra tekrar deneyin.',
                429 => 'Sağlayıcının istek veya kota sınırına ulaşıldı.',
                default => 'Sağlayıcı isteği reddetti. Modeli ve adresi kontrol edin.',
            }, $status);
        }
        $data = json_decode($raw, true, 48);
        $usage = (array) ($data['usage'] ?? []);
        $text = '';
        if (isset($body['input']) || isset($body['system'])) {
            $blocks = isset($body['input']) ? ($data['output'] ?? []) : [['content' => $data['content'] ?? []]];
            foreach (is_array($blocks) ? $blocks : [] as $block) {
                foreach (is_array($block['content'] ?? null) ? $block['content'] : [] as $part) {
                    if (in_array($part['type'] ?? null, ['output_text', 'text'], true) && is_string($part['text'] ?? null)) {
                        $text .= $part['text'];
                    }
                }
            }
        } else {
            $text = $data['choices'][0]['message']['content'] ?? null;
        }
        if (is_string($text) && str_starts_with(ltrim($text), '<thought>')) {
            $text = str_contains($text, '</thought>') ? substr($text, strrpos($text, '</thought>') + 10) : '';
        }
        if (!is_string($text) || trim($text) === '' || strlen($text) > 65536) {
            throw new \DomainException('Sağlayıcıdan geçerli bir metin yanıtı alınamadı.');
        }

        return trim($text);
    }

    private function readStream(\Symfony\Contracts\HttpClient\ResponseInterface $response, callable $emit, ?array &$usage): string
    {
        $pending = $text = '';
        $sent = $bytes = 0;
        $done = false;
        foreach ($this->client->stream($response) as $chunk) {
            $part = $chunk->getContent();
            $bytes += strlen($part);
            if ($bytes > 4194304) {
                throw new \LengthException();
            }
            $pending .= $part;
            while (($end = strpos($pending, "\n")) !== false) {
                $line = trim(substr($pending, 0, $end));
                $pending = substr($pending, $end + 1);
                if (!str_starts_with($line, 'data:')) {
                    continue;
                }
                $payload = trim(substr($line, 5));
                if ($payload === '[DONE]') {
                    $done = true;
                    continue;
                }
                $event = json_decode($payload, true, 48, JSON_THROW_ON_ERROR);
                $usage = array_replace($usage ?? [], (array) ($event['usage'] ?? $event['response']['usage'] ?? $event['message']['usage'] ?? []));
                $type = $event['type'] ?? '';
                if (isset($event['error']) || in_array($type, ['error', 'response.failed', 'response.incomplete'], true)) {
                    throw new \UnexpectedValueException();
                }
                if (in_array($type, ['message_stop', 'response.completed'], true)) {
                    $done = true;
                }
                $delta = match ($type) {
                    'response.output_text.delta' => $event['delta'] ?? '',
                    'content_block_delta' => $event['delta']['text'] ?? '',
                    default => $event['choices'][0]['delta']['content'] ?? '',
                };
                if (!is_string($delta) || $delta === '') {
                    continue;
                }
                $text .= $delta;
                if (strlen($text) > 65536) {
                    throw new \LengthException();
                }
                // Keep control tags out of the visible text even when split between chunks.
                if (!$sent && (str_starts_with(ltrim($text), '<') || str_starts_with(ltrim($text), '[') || trim($text) === '')) {
                    continue;
                }
                $limit = max(0, strlen($text) - 16);
                while ($limit && (ord($text[$limit]) & 0xc0) === 0x80) {
                    --$limit;
                }
                if ($limit > $sent) {
                    $emit(substr($text, $sent, $limit - $sent));
                    $sent = $limit;
                }
            }
        }
        if (str_starts_with(ltrim($text), '<thought>')) {
            $text = str_contains($text, '</thought>') ? substr($text, strrpos($text, '</thought>') + 10) : '';
        }
        if (!$done || trim($text) === '') {
            throw new \UnexpectedValueException();
        }

        return trim($text);
    }
}
