<?php

declare(strict_types=1);

namespace App\Module\Mail\Service;

use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;

/**
 * Privileged mail helper client using the root-owned script through sudo.
 * Sadece whitelist edilmiş subcommand'lar; argümanlar regex ile doğrulanır.
 */
class MailHelperClient
{
    public const HELPER_PATH = '/opt/panelix/scripts/mail/helper';

    private const SUBCOMMANDS = [
        'server-status',
        'queue-list',
        'queue-retry',
        'queue-delete',
        'queue-clear',
        'log-read',
        'mailbox-usage',
        'mailbox-purge',
        'domain-purge',
        'dkim-info',
        'reboot',
    ];

    public function __construct(private readonly CommandExecutor $commandExecutor = new CommandExecutor())
    {
    }

    /**
     * Servis durumları + ufw + fail2ban + queue + vmail boyutu.
     */
    public function serverStatus(): ?array
    {
        $data = $this->call('server-status');

        return $data['data'] ?? null;
    }

    public function queueList(): string
    {
        $data = $this->call('queue-list');

        return $data['data']['raw'] ?? '';
    }

    public function queueCount(): int
    {
        $data = $this->call('queue-list');

        return (int)($data['data']['count'] ?? 0);
    }

    public function readMailLog(string $email, int $lines = 100, string $mode = 'all'): string
    {
        $lines = max(10, min(500, $lines));
        $mode = in_array($mode, ['all', 'errors'], true) ? $mode : 'all';

        $data = $this->call('log-read', ['email' => $email, 'lines' => $lines, 'mode' => $mode]);

        return $data['data']['output'] ?? '';
    }

    public function mailboxUsage(string $domain, string $localPart): int
    {
        $data = $this->call('mailbox-usage', ['domain' => $domain, 'localpart' => $localPart]);

        return (int)($data['data']['bytes'] ?? 0);
    }

    public function purgeMailbox(string $domain, string $localPart): void
    {
        $this->call('mailbox-purge', ['domain' => $domain, 'localpart' => $localPart]);
    }

    public function purgeDomain(string $domain): void
    {
        $this->call('domain-purge', ['domain' => $domain]);
    }

    /**
     * DKIM bilgi: configured, selector, dns.host, dns.value.
     */
    public function dkimInfo(string $domain): ?array
    {
        try {
            $data = $this->call('dkim-info', ['domain' => $domain]);
        } catch (\Exception $e) {
            return null;
        }

        return $data['data'] ?? null;
    }

    public function reboot(): void
    {
        $this->call('reboot');
    }

    /**
     * Kuyruktaki ertelenen iletileri hemen teslim denemesi icin tetikler (postqueue -f).
     */
    public function flushQueue(): void
    {
        $this->call('queue-retry');
    }

    public function deleteQueueMessage(string $message): void
    {
        if (!preg_match('/^'.MailQueueParser::MESSAGE.'$/D', $message)) {
            throw new \InvalidArgumentException('Invalid Postfix queue identifier.');
        }

        $this->call('queue-delete', ['message' => $message]);
    }

    /**
     * Kuyruktaki tum iletileri siler (postsuper -d ALL).
     */
    public function deleteQueueAll(): void
    {
        $this->call('queue-clear');
    }

    private function call(string $subcommand, array $args = []): array
    {
        if (!in_array($subcommand, self::SUBCOMMANDS, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown mail helper subcommand "%s"', $subcommand));
        }

        $argString = '';

        foreach ($args as $key => $value) {
            $argString .= ' '.escapeshellarg('--'.$key.'='.$value);
        }

        $command = new Command();
        $command->setName('MailHelper:' . $subcommand);
        $command->setCommand(sprintf(
            '/usr/bin/sudo -n %s %s%s 2>&1',
            escapeshellarg(self::HELPER_PATH),
            escapeshellarg($subcommand),
            $argString
        ));

        $this->commandExecutor->execute($command, 60);

        $output = $command->output() ?? '{}';
        $data = json_decode($output, true);

        if (!is_array($data)) {
            throw new \RuntimeException(sprintf('Mail helper returned invalid JSON for "%s"', $subcommand));
        }

        if (($data['success'] ?? false) !== true) {
            throw new \RuntimeException($data['error'] ?? 'Mail helper call failed');
        }

        return $data;
    }
}