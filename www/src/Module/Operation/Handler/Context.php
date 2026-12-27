<?php

declare(strict_types=1);

namespace App\Module\Operation\Handler;

use App\Module\Operation\Entity\Operation;
use App\Module\Operation\Exception\Cancelled;
use Doctrine\DBAL\Connection;

/** İlerleme güncellemeleri işleyicinin bekleyen ORM değişikliklerini kaydetmez. */
final class Context
{
    public const LEASE = '+2 minutes';
    private const OUTPUT_LIMIT = 131072;

    private string $tail;

    public function __construct(
        private readonly Connection $connection,
        private readonly Operation $operation,
    ) {
        $this->tail = $operation->output() ?? '';
    }

    public function operation(): Operation
    {
        return $this->operation;
    }

    public function stage(string $stage): self
    {
        return $this->update(['stage' => $stage]);
    }

    public function progress(int $percent): self
    {
        return $this->update(['progress' => max(0, min(100, $percent))]);
    }

    public function output(string $line): self
    {
        $this->tail .= ('' === $this->tail ? '' : "\n").mb_scrub($line, 'UTF-8');
        if (strlen($this->tail) > self::OUTPUT_LIMIT) {
            $this->tail = "[truncated]\n".mb_strcut($this->tail, -(self::OUTPUT_LIMIT - 16), null, 'UTF-8');
        }

        return $this->update(['output' => $this->tail]);
    }

    public function heartbeat(): self
    {
        return $this->update(['lease_expires_at' => (new \DateTimeImmutable(self::LEASE))->format('Y-m-d H:i:s')]);
    }

    private function update(array $values): self
    {
        $query = $this->connection->createQueryBuilder()->update('operation');
        foreach ($values as $column => $value) {
            $query->set($column, $query->createNamedParameter($value));
        }
        $changed = $query->where("id = :id AND status = 'running' AND lease_owner = :owner AND lease_expires_at > :now")
            ->setParameter('id', $this->operation->id())
            ->setParameter('owner', $this->operation->leaseOwner())
            ->setParameter('now', (new \DateTimeImmutable())->format('Y-m-d H:i:s'))
            ->executeStatement();
        if (0 === $changed && $this->cancelled()) {
            throw new Cancelled();
        }

        return $this;
    }

    public function cancelled(): bool
    {
        return !$this->connection->fetchOne(
            "SELECT 1 FROM operation WHERE id = ? AND status = 'running' AND lease_owner = ? AND lease_expires_at > ?",
            [$this->operation->id(), $this->operation->leaseOwner(), (new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        );
    }
}
