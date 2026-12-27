<?php

declare(strict_types=1);

namespace App\Module\Fail2ban\Service;

use App\Module\Panel\Service\EventQueue;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use Symfony\Component\Security\Core\User\UserInterface;

final class Fail2ban
{
    public function __construct(private readonly CommandExecutor $executor)
    {
    }

    public function overview(): array
    {
        $summary = ['available' => false, 'jails' => [], 'totalCurrentlyBanned' => 0, 'totalBannedIps' => []];

        try {
            $output = $this->run('status');
        } catch (\RuntimeException) {
            return $summary;
        }

        if (!preg_match('/Jail list:\h*([^\r\n]*)/', $output, $match)) {
            return $summary;
        }

        $names = preg_split('/\s*,\s*/', trim($match[1]), -1, PREG_SPLIT_NO_EMPTY);
        sort($names, SORT_STRING);
        $summary['available'] = true;
        $addresses = [];
        foreach ($names as $name) {
            $status = $this->status($name);
            if ($status === null) {
                $summary['available'] = false;

                continue;
            }
            $summary['jails'][] = $status;
            $summary['totalCurrentlyBanned'] += $status['currentlyBanned'];
            foreach ($status['bannedIps'] as $ip) {
                $addresses[$ip] = true;
            }
        }

        $summary['totalBannedIps'] = array_keys($addresses);
        sort($summary['totalBannedIps'], SORT_STRING);

        return $summary;
    }

    public function status(string $jail): ?array
    {
        if (!$this->valid($jail)) {
            return null;
        }

        try {
            $output = $this->run('status '.escapeshellarg($jail));
        } catch (\RuntimeException) {
            return null;
        }

        $status = ['jail' => $jail];
        foreach ([
            'currentlyFailed' => 'Currently failed',
            'totalFailed' => 'Total failed',
            'currentlyBanned' => 'Currently banned',
            'totalBanned' => 'Total banned',
        ] as $key => $label) {
            if (!preg_match('/'.$label.':\h*(\d+)\h*\r?$/mi', $output, $match)) {
                return null;
            }
            $status[$key] = (int) $match[1];
        }

        $status['bannedIps'] = [];
        if (preg_match('/Banned IP list:\h*([^\r\n]*)/', $output, $match)) {
            foreach (preg_split('/\s+/', trim($match[1])) as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    $status['bannedIps'][] = inet_ntop(inet_pton($ip));
                }
            }
        }

        return $status;
    }

    public function ban(string $jail, string $ip, ?UserInterface $actor = null): bool
    {
        return $this->change($jail, $ip, true, $actor);
    }

    public function unban(string $jail, string $ip, ?UserInterface $actor = null): bool
    {
        return $this->change($jail, $ip, false, $actor);
    }

    private function change(string $jail, string $ip, bool $ban, ?UserInterface $actor): bool
    {
        if (!$this->valid($jail) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new \InvalidArgumentException('Invalid jail or IP address.');
        }

        $ip = inet_ntop(inet_pton($ip));
        $event = $ban ? EventQueue::EVENT_FAIL2BAN_BAN : EventQueue::EVENT_FAIL2BAN_UNBAN;
        $result = 'failed';
        try {
            $output = $this->run(sprintf('set %s %s %s', escapeshellarg($jail), $ban ? 'banip' : 'unbanip', escapeshellarg($ip)));
            $result = match ($output) {
                '1' => 'succeeded',
                '0' => 'unchanged',
                default => throw new \RuntimeException('Unexpected Fail2ban response.'),
            };

            return $result === 'succeeded';
        } finally {
            EventQueue::addEvent($event, $actor, ['jail' => $jail, 'ip' => $ip], meta: ['actor' => $actor ?? 'system', 'result' => $result]);
        }
    }

    private function valid(string $jail): bool
    {
        return preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/D', $jail) === 1;
    }

    private function run(string $arguments): string
    {
        $command = new Command();
        $command->setName('Fail2ban');
        $command->setCommand('LC_ALL=C /usr/bin/sudo -n /usr/bin/fail2ban-client '.$arguments);
        $this->executor->execute($command, 30);

        return trim((string) $command->output());
    }
}
