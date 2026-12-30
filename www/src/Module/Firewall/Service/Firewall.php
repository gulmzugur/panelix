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

    /** Read both address families separately. A UFW application can span multiple protocols. */
    public function inventory(array $saved): array
    {
        try {
            $output = $this->run('status verbose');
        } catch (\RuntimeException) {
            $output = '';
        }
        return self::parseInventory($output, $saved);
    }

    public static function protectsPanel(FirewallRule $rule): bool
    {
        foreach (explode(',', $rule->port()) as $range) {
            $bounds = explode('-', $range);
            if ((int) $bounds[0] <= 8443 && (int) end($bounds) >= 8443) {
                return true;
            }
        }
        return false;
    }

    /** @param list<FirewallRule> $saved */
    public static function parseInventory(string $output, array $saved): array
    {
        $active = match (strtok($output, "\r\n")) {
            'Status: active' => true,
            'Status: inactive' => false,
            default => null,
        };
        $rows = $allowed = [];
        $pending = [];
        foreach ($saved as $rule) {
            $pending[self::key($rule)] = $rule;
        }
        foreach (preg_split('/\R/', $output) as $line) {
            [$spec, $comment] = array_pad(explode(' # ', $line, 2), 2, '');
            if (!preg_match('/^(.+?)\s+(ALLOW|REJECT|DENY|LIMIT)\s+(IN|OUT|FWD)\s+(.+?)\s*$/D', $spec, $m)) {
                continue;
            }
            [, $target, $action, $direction, $source] = $m;
            $v6 = str_contains($target.$source, '(v6)') || str_contains($source, '::');
            $source = str_replace(' (v6)', '', $source);
            $target = str_replace(' (v6)', '', $target);
            $source = $source === 'Anywhere' ? ($v6 ? '::/0' : '0.0.0.0/0') : $source;
            $profile = $protocol = '';
            $port = $target;
            $rule = null;
            $locked = false;
            if (preg_match('~^([0-9,:]+)/([a-z]+)(?: \((.+)\))?$~D', $target, $parts)) {
                $port = str_replace(':', '-', $parts[1]);
                $protocol = $parts[2];
                $profile = $parts[3] ?? '';
                try {
                    $rule = new FirewallRule('custom', $port, $protocol, $source);
                } catch (\InvalidArgumentException) {
                    // Complex interface and forwarding rules are displayed without an unsafe approximation.
                }
            }
            $locked = $rule && self::protectsPanel($rule);
            $entry = null;
            if ($rule && $direction === 'IN' && $action === 'ALLOW') {
                $rule->toggle();
                $allowed[] = $rule;
                if ($profile === '') {
                    $entry = $pending[self::key($rule)] ?? null;
                    unset($pending[self::key($rule)]);
                }
            }
            $manageable = $active === true && !$locked && $rule && $direction === 'IN' && $profile === '';
            $name = $profile ?: (trim($comment) ?: (FirewallRule::TYPES[$port] ?? 'Özel kural'));
            $rows[] = compact('name', 'source', 'port', 'protocol', 'action', 'direction', 'v6', 'locked', 'manageable', 'rule', 'entry')
                + ['key' => hash('sha256', $line), 'live' => true, 'comment' => trim($comment)];
        }
        foreach ($pending as $entry) {
            $rows[] = [
                'name' => $entry->comment() ?? FirewallRule::TYPES[$entry->port()] ?? 'Özel kural',
                'port' => $entry->port(), 'protocol' => $entry->protocol(), 'source' => $entry->sourceIp(),
                'action' => 'ALLOW', 'direction' => 'IN', 'v6' => str_contains($entry->sourceIp(), ':'),
                'live' => false, 'locked' => self::protectsPanel($entry), 'manageable' => $active === true && !self::protectsPanel($entry),
                'entry' => $entry, 'rule' => $entry, 'key' => hash('sha256', self::key($entry).'|'.$entry->uuid().'|'.$entry->comment()), 'comment' => $entry->comment() ?? '',
            ];
        }

        return ['rules' => $rows, 'ufwActive' => $active, 'portCount' => self::portCount($allowed)];
    }

    private static function key(FirewallRule $rule): string
    {
        return implode('|', [$rule->port(), $rule->protocol(), $rule->sourceIp()]);
    }

    public function removeIncoming(FirewallRule $rule, string $action): void
    {
        if (self::protectsPanel($rule) || !in_array($action, ['ALLOW', 'DENY', 'REJECT', 'LIMIT'], true)) {
            throw new \InvalidArgumentException();
        }
        $this->run('--force delete '.$this->specification($rule, strtolower($action)));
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
        if (self::protectsPanel($rule)) {
            throw new \InvalidArgumentException('Reserved panel port.');
        }
        $suffix = $rule->comment() !== null ? ' comment '.escapeshellarg($rule->comment()) : '';
        $output = $this->run($this->specification($rule).$suffix);
        if (str_contains($output, 'Skipping adding existing rule')) {
            throw new \RuntimeException('Rule already managed outside the panel.');
        }
    }

    public function updateComment(FirewallRule $rule): void
    {
        if (self::protectsPanel($rule)) {
            throw new \InvalidArgumentException('Reserved panel port.');
        }
        $this->run($this->specification($rule).' comment '.escapeshellarg($rule->comment() ?? ''));
    }

    public function remove(FirewallRule $rule): void
    {
        $this->removeIncoming($rule, 'ALLOW');
    }

    private function specification(FirewallRule $rule, string $action = 'allow'): string
    {
        return sprintf(
            '%s proto %s from %s to any port %s',
            $action,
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
