<?php

declare(strict_types=1);

namespace App\Module\Operation\Service;

use App\Module\Operation\Entity\Attempt;
use App\Module\Operation\Entity\Operation;
use App\Module\Operation\Status;
use App\Shared\Database\Uuid;
use Doctrine\ORM\EntityManagerInterface;

final class Operations
{
    public const PAGE_SIZE = 50;

    private const SOURCES = <<<'SQL'
        FROM operation o
        LEFT JOIN "user" u ON o.actor_type = 'user' AND u.id = o.actor_id
        LEFT JOIN account_user m ON o.actor_type = 'account_user' AND m.id = o.actor_id
        LEFT JOIN backup_plan p ON o.resource_type = 'backup_plan' AND p.id = o.resource_id
        SQL;

    public function __construct(private readonly EntityManagerInterface $entities)
    {
    }

    public function find(string $uuid): ?Operation
    {
        $uuid = Uuid::parse($uuid);

        return $uuid === null ? null : $this->entities->getRepository(Operation::class)->findOneBy(['uuid' => $uuid]);
    }

    /** @return list<array<string, mixed>> */
    public function list(?Status $status, int $page = 1): array
    {
        $sql = <<<'SQL'
            SELECT o.uuid, o.type, o.status, o.progress, o.created_at AS created,
                   o.started_at AS started, o.finished_at AS finished,
                   o.actor_type AS actorType, o.resource_type AS resourceType,
                   COALESCE(u.uuid, m.uuid) AS actor, p.uuid AS resource
            SQL;
        $sql .= ' '.self::SOURCES;
        $params = [];
        if ($status !== null) {
            $sql .= ' WHERE o.status = ?';
            $params[] = $status->value;
        }
        $sql .= ' ORDER BY o.created_at DESC, o.id DESC LIMIT ? OFFSET ?';
        $params[] = self::PAGE_SIZE;
        $params[] = (max(1, $page) - 1) * self::PAGE_SIZE;

        return $this->entities->getConnection()->fetchAllAssociative($sql, $params);
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return array_map('intval', $this->entities->getConnection()->fetchAllKeyValue(
            'SELECT status, COUNT(*) FROM operation GROUP BY status',
        ));
    }

    public function references(Operation $operation): array
    {
        return $this->entities->getConnection()->fetchAssociative(
            'SELECT COALESCE(u.uuid, m.uuid) AS actor, p.uuid AS resource '.self::SOURCES.' WHERE o.id = ?',
            [$operation->id()],
        ) ?: [];
    }

    /** @return list<Attempt> */
    public function attempts(Operation $operation): array
    {
        return $this->entities->getRepository(Attempt::class)
            ->findBy(['operation' => $operation], ['attemptNo' => 'ASC']);
    }
}
