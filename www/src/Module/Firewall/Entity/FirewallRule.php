<?php

declare(strict_types=1);

namespace App\Module\Firewall\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'firewall_rule')]
#[ORM\UniqueConstraint(name: 'uniq_firewall_rule', columns: ['protocol', 'port', 'source_ip'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class FirewallRule
{
    use HasPublicUuid;
    use Timestamps;

    public const DEFAULT_TYPE = 'custom';
    public const TYPES = [
        '22'          => 'SSH/SFTP',
        '20-21'       => 'FTP',
        '80'          => 'HTTP',
        '443'         => 'HTTPS',
        '8443'        => 'Panelix',
        '3306'        => 'MySQL',
        '5432'        => 'PostgreSQL',
        '27017'       => 'MongoDB',
        '6379'        => 'Redis',
        '465'         => 'SMTPS',
        '587'         => 'SMTP Submission',
        '993'         => 'IMAPS',
        '25'          => 'SMTP',
        'custom'      => 'Custom',
    ];

    public const PROTOCOL_TCP = 'tcp';
    public const PROTOCOL_UDP = 'udp';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = false;

    #[ORM\Column(name: 'rule_comment', type: 'text', nullable: true)]
    private ?string $comment = null;

    public function replaceWith(self $rule): void
    {
        $this->type = self::DEFAULT_TYPE;
        $this->port = $rule->port;
        $this->protocol = $rule->protocol;
        $this->sourceIp = $rule->sourceIp;
        $this->comment = $rule->comment;
        $this->isActive = $rule->isActive;
    }

    public function comment(): ?string
    {
        return $this->comment;
    }

    public function setComment(string $value): void
    {
        $this->comment = trim($value) ?: null;
    }

    public function __construct(
        #[ORM\Column(length: 64)]
        private string $type,
        #[ORM\Column(length: 64)]
        private string $port,
        #[ORM\Column(length: 8)]
        private string $protocol,
        #[ORM\Column(length: 64)]
        private string $sourceIp,
    ) {
        if (!isset(self::TYPES[$type]) || !in_array($protocol, [self::PROTOCOL_TCP, self::PROTOCOL_UDP], true)) {
            throw new \InvalidArgumentException('Invalid firewall rule.');
        }

        $this->port = self::ports(self::DEFAULT_TYPE === $type ? $port : $type);
        $this->sourceIp = self::source($sourceIp);
    }

    private static function ports(string $input): string
    {
        if (strlen($input) > 64) {
            throw new \InvalidArgumentException('Port list too long.');
        }

        $ranges = [];
        foreach (explode(',', $input) as $range) {
            if (!preg_match('/^([1-9]\d{0,4})(?:-([1-9]\d{0,4}))?$/D', $range, $matches)) {
                throw new \InvalidArgumentException('Invalid port.');
            }
            $start = (int) $matches[1];
            $end = (int) ($matches[2] ?? $matches[1]);
            if ($end > 65535 || $end < $start) {
                throw new \InvalidArgumentException('Invalid port range.');
            }
            $ranges[$start] = max($ranges[$start] ?? 0, $end);
        }

        ksort($ranges, SORT_NUMERIC);
        $ports = [];
        foreach ($ranges as $start => $end) {
            $last = array_key_last($ports);
            if ($last !== null && $start <= $ports[$last]) {
                $ports[$last] = max($ports[$last], $end);
            } else {
                $ports[$start] = $end;
            }
        }

        // UFW counts a range as two ports in a multiport rule.
        $slots = 0;
        $parts = [];
        foreach ($ports as $start => $end) {
            $slots += $start === $end ? 1 : 2;
            $parts[] = $start === $end ? (string) $start : $start.'-'.$end;
        }
        if ($slots > 15) {
            throw new \InvalidArgumentException('Too many ports.');
        }

        return implode(',', $parts);
    }

    private static function source(string $input): string
    {
        [$ip, $prefix] = array_pad(explode('/', $input, 2), 2, null);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new \InvalidArgumentException('Invalid source address.');
        }

        $bytes = inet_pton($ip);
        $bits = strlen($bytes) * 8;
        if ($prefix === null) {
            return inet_ntop($bytes);
        }
        if (!preg_match('/^(?:0|[1-9]\d{0,2})$/D', $prefix) || (int) $prefix > $bits) {
            throw new \InvalidArgumentException('Invalid source prefix.');
        }

        $length = (int) $prefix;
        if ($length === $bits) {
            return inet_ntop($bytes);
        }

        // Keep the network address UFW uses for both addition and deletion.
        for ($i = 0; $i < strlen($bytes); ++$i) {
            $keep = min(8, max(0, $length - 8 * $i));
            $bytes[$i] = chr(ord($bytes[$i]) & (255 << (8 - $keep)));
        }

        return inet_ntop($bytes).'/'.$length;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function port(): string
    {
        return $this->port;
    }

    public function protocol(): string
    {
        return $this->protocol;
    }

    public function sourceIp(): string
    {
        return $this->sourceIp;
    }

    public function active(): bool
    {
        return $this->isActive;
    }

    public function toggle(): void
    {
        $this->isActive = !$this->isActive;
    }
}
