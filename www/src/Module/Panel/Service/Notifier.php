<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Bildirim kanalları.
 * Kanal ayarları Config tablosundan okunur:
 *   notification_email            — virgülle ayrılmış alıcılar
 *   notification_telegram_bot     — bot token
 *   notification_telegram_chat    — chat id
 *   notification_slack_webhook    — webhook URL
 * Hiçbir kanal hatası akışı bozmaz (try/catch — bildirim best-effort'tur).
 */
class Notifier
{
    private const CHANNEL_KEYS = [
        'email' => 'notification_email',
        'telegram' => 'notification_telegram_bot',
        'slack' => 'notification_slack_webhook',
    ];

    public const DEFAULTS = [
        'notify_channel_email' => true,
        'notify_channel_telegram' => false,
        'notify_channel_slack' => false,
        'notify_event_service_down' => true,
        'notify_event_ssl_expiry' => true,
        'notify_event_disk_usage' => true,
        'notify_event_fail2ban' => true,
        'notify_event_backup' => true,
        'notify_event_update' => true,
        'notify_event_operation' => true,
        'notify_event_deploy' => true,
        'notify_event_service' => true,
        'notify_event_certificate' => true,
        'notify_event_access' => true,
        'notify_event_account' => true,
        'notify_event_site' => true,
        'notify_event_database' => true,
        'notify_event_mail' => true,
        'notify_event_jobs' => true,
        'notify_event_docker' => true,
        'notify_event_integrations' => true,
        'notify_event_files' => true,
    ];

    public function __construct(
        private readonly Settings $settings,
        private readonly MailerInterface $mailer,
        private readonly ?ExternalConnections $connections = null,
    ) {
    }

    public static function preferences(array $values): array
    {
        $preferences = self::DEFAULTS;
        foreach (self::DEFAULTS as $key => $default) {
            if (isset($values[$key])) {
                $preferences[$key] = $values[$key] === '1';
            }
        }

        return $preferences;
    }

    public function notify(string $subject, string $message, string $level = 'warning', ?string $event = null): void
    {
        $config = $this->settings->values([
            ...array_values(self::CHANNEL_KEYS),
            'notification_telegram_chat',
            ...array_keys(self::DEFAULTS),
        ]);
        $enabled = self::preferences($config);
        if ($event !== null && !($enabled['notify_event_'.$event] ?? true)) {
            return;
        }

        try {
            $this->connections?->webhook($subject, $message, $level);
        } catch (\Exception) {
            // A failed destination must not prevent delivery to the other channels.
        }
        foreach (self::CHANNEL_KEYS as $channel => $configKey) {
            $value = trim($config[$configKey] ?? '');

            if (!$enabled['notify_channel_'.$channel] || $value === '') {
                continue;
            }

            try {
                match ($channel) {
                    'email' => $this->sendEmails($value, $subject, $message, $level),
                    'telegram' => $this->sendTelegram($value, trim($config['notification_telegram_chat'] ?? ''), $subject, $message),
                    'slack' => $this->sendSlack($value, $subject, $message),
                };
            } catch (\Exception $e) {
                // bildirim hatası iş akışını bozmaz
            }
        }
    }

    /**
     * Kanal yapılandırma durumu (UI overview için).
     */
    public function channelStatus(): array
    {
        $values = $this->settings->values([...array_values(self::CHANNEL_KEYS), 'notification_telegram_chat']);
        $status = [];
        foreach (self::CHANNEL_KEYS as $channel => $key) {
            $status[$channel] = trim($values[$key] ?? '') !== '';
        }
        $status['telegram'] = $status['telegram'] && trim($values['notification_telegram_chat'] ?? '') !== '';

        return $status;
    }

    private function sendEmails(string $recipients, string $subject, string $message, string $level): void
    {
        foreach (preg_split('/\s*,\s*/', $recipients) as $to) {
            if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $email = (new Email())
                ->from('panelix@' . (gethostname() ?: 'localhost'))
                ->to($to)
                ->subject(sprintf('[Panelix][%s] %s', strtoupper($level), $subject))
                ->text($message);

            $this->mailer->send($email);
        }
    }

    public function configureChannel(string $channel, #[\SensitiveParameter] ?string $secret, string $chat = ''): void
    {
        if (!in_array($channel, ['telegram', 'slack'], true)) {
            throw new \InvalidArgumentException();
        }
        if ($secret !== null) {
            $valid = $channel === 'telegram'
                ? preg_match('/^[0-9]{5,16}:[a-zA-Z0-9_-]{30,100}$/D', $secret)
                    && preg_match('/^(?:-?[0-9]{1,20}|@[a-zA-Z0-9_]{5,32})$/D', $chat)
                : preg_match('~^https://hooks\.slack\.com/services/[a-zA-Z0-9_-]{5,64}/[a-zA-Z0-9_-]{5,64}/[a-zA-Z0-9_-]{10,128}$~D', $secret);
            if (!$valid) {
                throw new \InvalidArgumentException();
            }
        }

        $changes = [self::CHANNEL_KEYS[$channel] => $secret];
        if ($channel === 'telegram') {
            $changes['notification_telegram_chat'] = $secret === null ? null : $chat;
        }
        $this->settings->save($changes);
    }

    public function testChannel(string $channel): bool
    {
        if (!in_array($channel, ['telegram', 'slack'], true) || !$this->channelStatus()[$channel]) {
            return false;
        }
        $value = (string) $this->settings->get(self::CHANNEL_KEYS[$channel]);
        if ($channel === 'telegram') {
            return $this->sendTelegram($value, (string) $this->settings->get('notification_telegram_chat'), 'Panelix', 'Deneme bildirimi');
        }

        return $this->sendSlack($value, 'Panelix', 'Deneme bildirimi');
    }

    private function sendTelegram(string $botToken, string $chatId, string $subject, string $message): bool
    {
        if ($chatId === '') {
            return false;
        }

        $response = $this->httpPost(
            sprintf('https://api.telegram.org/bot%s/sendMessage', $botToken),
            json_encode([
                'chat_id' => $chatId,
                'text' => sprintf("Panelix — %s\n%s", $subject, $message),
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            ['Content-Type: application/json']
        );

        return (json_decode($response, true)['ok'] ?? false) === true;
    }

    private function sendSlack(string $webhookUrl, string $subject, string $message): bool
    {
        $response = $this->httpPost(
            $webhookUrl,
            json_encode([
                'text' => sprintf("Panelix — %s\n%s", $subject, $message),
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            ['Content-Type: application/json']
        );

        return trim($response) === 'ok';
    }

    /**
     * Bağımlılıksız POST (PHP stream wrapper, 10sn timeout).
     */
    private function httpPost(string $url, string $body, array $headers): string
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => false,
                'follow_location' => 0,
            ],
            'ssl' => [
                'verify_peer' => true,
            ],
        ]);

        return (string)@file_get_contents($url, false, $context);
    }
}
