<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Provider;

use App\Module\AiAssistant\Capability\Diagnostics\SiteReview;
use App\Module\AiAssistant\Security\Ledger;

final class Requests
{
    public function __construct(private readonly Ledger $ledger)
    {
    }

    public function send(Gateway $gateway, string $scope, string $chat, array $primary, array $messages,
        string $effort = '', ?callable $emit = null, ?array $fallback = null): array
    {
        $sent = false;
        $stream = $emit ? static function (string $text) use (&$sent, $emit): void {
            $sent = true;
            $emit($text);
        } : null;
        $bytes = strlen(json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
            + strlen(PanelPrompt::INSTRUCTIONS.SiteReview::instructions()) + 256;
        $attempts = [$primary];
        if ($fallback) {
            $attempts[] = $fallback;
        } elseif (Gateway::providerName($primary['kind']) === 'Google AI Studio' && str_starts_with($primary['model'], 'gemma-4-')) {
            $attempts[] = $primary;
        }
        foreach ($attempts as $index => $provider) {
            $max = Gateway::providerName($provider['kind']) === 'OpenAI' ? 4096 : 2048;
            $id = $this->ledger->begin($scope, $provider, $chat, 'request', tokens:$bytes + $max);
            $started = hrtime(true);
            $usage = [];
            $state = 'error';
            $answer = '';
            try {
                $answer = $gateway->reply($provider, $messages, $index ? '' : $effort, $stream, $usage);
                $state = 'ok';
                return [$answer, $provider];
            } catch (\DomainException $e) {
                if ($sent || $index || count($attempts) < 2 || !in_array($e->getCode(), $fallback ? [429, 502, 503, 504] : [503], true)) {
                    throw $e;
                }
            } finally {
                $prefs = json_decode($provider['preferences'] ?? '{}', true);
                $input = $usage['input_tokens'] ?? $usage['prompt_tokens'] ?? null;
                $output = $usage['output_tokens'] ?? $usage['completion_tokens'] ?? null;
                $estimated = (int) (!is_numeric($input) || !is_numeric($output));
                $input = max(0, (int) ($input ?? ceil($bytes/3)));
                $output = max(0, (int) ($output ?? ceil(strlen($answer)/3)));
                $tokens = $input + $output;
                $cost = isset($prefs['input'], $prefs['output'])
                    ? ($input*$prefs['input'] + $output*$prefs['output'])/1000000 : null;
                $latency = (int) ((hrtime(true)-$started)/1000000);
                $this->ledger->finish($id, $state, usage:compact('tokens', 'estimated', 'cost', 'latency'));
            }
        }
        throw new \DomainException('Sağlayıcı seçin.');
    }
}
