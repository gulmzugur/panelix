<?php

declare(strict_types=1);

namespace App\Module\Firewall\Service;

use App\Module\Firewall\Entity\FirewallRule;
use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;

final class Firewall
{
    public function __construct(private readonly CommandExecutor $executor)
    {
    }

    /** @param iterable<FirewallRule> $rules */
    public static function portCount(iterable $rules): int
    {
        $ranges = [];
        foreach ($rules as $rule) {
            if (!$rule->active()) {
                continue;
            }
            foreach (explode(',', $rule->port()) as $range) {
                $bounds = explode('-', $range);
                $start = (int) $bounds[0];
                $ranges[$start] = max($ranges[$start] ?? 0, (int) ($bounds[1] ?? $start));
            }
        }

        ksort($ranges, SORT_NUMERIC);
        $count = 0;
        $last = 0;
        foreach ($ranges as $start => $end) {
            $count += max(0, $end - max($start - 1, $last));
            $last = max($last, $end);
        }

        return $count;
    }

    public function active(): ?bool
    {
        try {
            $status = $this->run('status');
        } catch (\RuntimeException) {
            return null;
        }

        return match (strtok($status, "\r\n")) {
            'Status: active' => true,
            'Status: inactive' => false,
            default => null,
        };
    }

    public function enable(): void
    {
        $this->run('--force enable');
    }

    public function disable(): void
    {
        $this->run('--force disable');
    }

    public function allow(FirewallRule $rule): void
    {
        $output = $this->run($this->specification($rule));
        if (str_contains($output, 'Skipping adding existing rule')) {
            throw new \RuntimeException('Rule already managed outside the panel.');
        }
    }

    public function remove(FirewallRule $rule): void
    {
        $this->run('--force delete '.$this->specification($rule));
    }

    private function specification(FirewallRule $rule): string
    {
        return sprintf(
            'allow proto %s from %s to any port %s',
            escapeshellarg($rule->protocol()),
            escapeshellarg($rule->sourceIp()),
            escapeshellarg(str_replace('-', ':', $rule->port())),
        );
    }

    private function run(string $arguments): string
    {
        $command = new Command();
        $command->setName('Firewall');
        $command->setCommand('LC_ALL=C /usr/bin/sudo -n /usr/sbin/ufw '.$arguments);
        $this->executor->execute($command, 30);

        return trim((string) $command->output());
    }
}
