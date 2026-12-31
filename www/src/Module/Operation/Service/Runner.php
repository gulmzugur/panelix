<?php

declare(strict_types=1);

namespace App\Module\Operation\Service;

use App\Module\Operation\Entity\Attempt;
use App\Module\Operation\Entity\Operation;
use App\Module\Operation\Exception\Cancelled;
use App\Module\Operation\Exception\Exception;
use App\Module\Operation\Handler\Context;
use App\Module\Operation\Handler\Registry;
use App\Module\Operation\Status;
use App\Module\Panel\Entity\Event;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\EventQueue;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final class Runner
{
    public function __construct(
        private readonly Registry $registry,
        private readonly EntityManagerInterface $entities,
    ) {
    }

    public function work(): bool
    {
        $this->reclaim();
        $operation = $this->claim();
        if (null === $operation) {
            return false;
        }

        $context = new Context($this->entities->getConnection(), $operation);
        $started = hrtime(true);
        $status = Status::SUCCEEDED;
        $code = null;
        try {
            $handler = $this->registry->handler($operation->type()) ?? throw Exception::unsupported($operation->type());
            $context->heartbeat();
            $handler->run($operation, $context);
        } catch (Cancelled) {
            $status = Status::CANCELLED;
            $code = 'cancelled';
        } catch (\Throwable $error) {
            $status = Status::FAILED;
            $code = substr((new \ReflectionClass($error))->getShortName(), 0, 64);
        }

        // İşleyicinin kaydetmediği değişiklikler denetim kaydıyla birlikte yazılmamalı.
        $this->entities->clear();
        $this->finish($operation, $status, $code, duration: (int) ((hrtime(true) - $started) / 1e6));

        return true;
    }

    private function reclaim(): void
    {
        $now = new \DateTimeImmutable();
        $query = $this->entities->createQueryBuilder()
            ->select('o')->from(Operation::class, 'o')
            ->where('o.status = :status AND o.leaseOwner IS NOT NULL AND o.leaseExpiresAt <= :now')
            ->setParameter('status', Status::RUNNING->value)
            ->setParameter('now', $now)
            ->orderBy('o.leaseExpiresAt', 'ASC')
            ->setMaxResults(100)
            ->getQuery()->setHint(Query::HINT_REFRESH, true);

        do {
            $stale = $query->getResult();
            foreach ($stale as $operation) {
                $this->finish($operation, Status::FAILED, 'lease', $now);
            }
        } while (count($stale) === 100);
    }

    private function claim(): ?Operation
    {
        $connection = $this->entities->getConnection();
        $candidates = $connection->fetchFirstColumn(
            "SELECT id FROM operation WHERE status = 'queued' ORDER BY created_at, id LIMIT 10",
        );

        foreach ($candidates as $id) {
            $operation = $connection->transactional(function () use ($connection, $id): ?Operation {
                $now = new \DateTimeImmutable();
                $changed = $connection->executeStatement(
                    "UPDATE operation SET status = 'running', lease_owner = :owner, lease_expires_at = :expires,
                     started_at = COALESCE(started_at, :now), error_code = NULL WHERE id = :id AND status = 'queued'",
                    [
                        'owner' => bin2hex(random_bytes(16)),
                        'expires' => $now->modify(Context::LEASE)->format('Y-m-d H:i:s'),
                        'now' => $now->format('Y-m-d H:i:s'),
                        'id' => $id,
                    ],
                );
                if (0 === $changed) {
                    return null;
                }

                $this->entities->clear();
                $task = $this->entities->find(Operation::class, (int) $id);
                $number = $connection->fetchOne(
                    'SELECT COALESCE(MAX(attempt_no), 0) + 1 FROM operation_attempt WHERE operation_id = ?',
                    [$id],
                );
                $attempt = new Attempt();
                $attempt->setOperation($task);
                $attempt->setAttemptNo((int) $number);
                $attempt->setStatus(Status::RUNNING);
                $attempt->setStartedAt($now);
                $this->entities->persist($attempt);
                $this->entities->flush();

                return $task;
            });
            if (null !== $operation) {
                return $operation;
            }
        }

        return null;
    }

    public function cancel(Operation $operation, ?User $actor = null): bool
    {
        $connection = $this->entities->getConnection();

        return $connection->transactional(function () use ($connection, $operation, $actor): bool {
            $now = new \DateTimeImmutable();
            $changed = $connection->executeStatement(
                "UPDATE operation SET status = 'cancelled', finished_at = ?, stage = NULL, progress = NULL,
                 lease_owner = NULL, lease_expires_at = NULL
                 WHERE id = ? AND cancellable = 1 AND status IN ('queued', 'running')",
                [$now->format('Y-m-d H:i:s'), $operation->id()],
            );
            if (0 === $changed) {
                return false;
            }

            $this->close($operation, Status::CANCELLED, 'cancelled', $now);
            $this->audit($operation->id(), EventQueue::EVENT_OPERATION_CANCELLED, 'cancelled', $actor);

            return true;
        });
    }

    public function retry(Operation $operation, ?User $actor = null): bool
    {
        $connection = $this->entities->getConnection();

        return $connection->transactional(function () use ($connection, $operation, $actor): bool {
            $changed = $connection->executeStatement(
                "UPDATE operation SET status = 'queued', retries = 0, error_code = NULL, output = NULL,
                 started_at = NULL, finished_at = NULL, lease_owner = NULL, lease_expires_at = NULL,
                 stage = NULL, progress = NULL, correlation_id = ? WHERE id = ? AND status = 'failed'",
                [bin2hex(random_bytes(8)), $operation->id()],
            );
            if (0 === $changed) {
                return false;
            }

            $this->audit($operation->id(), EventQueue::EVENT_OPERATION_RETRIED, 'queued', $actor);

            return true;
        });
    }

    private function finish(Operation $operation, Status $status, ?string $code, ?\DateTimeImmutable $expired = null, ?int $duration = null): void
    {
        $connection = $this->entities->getConnection();
        $connection->transactional(function () use ($connection, $operation, $status, $code, $expired, $duration): void {
            $now = new \DateTimeImmutable();
            $retry = Status::FAILED === $status && $operation->retries() < $operation->maxRetries();
            $params = [
                'status' => $retry ? Status::QUEUED->value : $status->value,
                'finished' => $retry ? null : $now->format('Y-m-d H:i:s'),
                'error' => $retry ? null : $code,
                'progress' => Status::SUCCEEDED === $status ? 100 : null,
                'retries' => $operation->retries() + (int) $retry,
                'id' => $operation->id(),
                'owner' => $operation->leaseOwner(),
            ];
            $sql = "UPDATE operation SET status = :status, finished_at = :finished, error_code = :error,
                    progress = :progress, retries = :retries, stage = NULL, lease_owner = NULL, lease_expires_at = NULL
                    WHERE id = :id AND status = 'running' AND lease_owner = :owner";
            $sql .= $expired ? ' AND lease_expires_at <= :deadline' : ' AND lease_expires_at > :deadline';
            $params['deadline'] = ($expired ?? $now)->format('Y-m-d H:i:s');
            if (0 === $connection->executeStatement($sql, $params)) {
                return;
            }

            $this->close($operation, $status, $code, $now, $duration);
            if (!$retry) {
                $this->audit($operation->id(), 'OPERATION_'.strtoupper($status->value), $status->value);
            }
        });
        $this->entities->clear();
    }

    private function close(Operation $operation, Status $status, ?string $code, \DateTimeImmutable $now, ?int $duration = null): void
    {
        $connection = $this->entities->getConnection();
        if (null === $duration) {
            $start = $connection->fetchOne(
                "SELECT started_at FROM operation_attempt WHERE operation_id = ? AND status = 'running'",
                [$operation->id()],
            );
            if (false === $start) {
                return;
            }
            $duration = max(0, $now->getTimestamp() - (new \DateTimeImmutable($start))->getTimestamp()) * 1000;
        }

        $connection->executeStatement(
            "UPDATE operation_attempt SET status = ?, finished_at = ?, error_code = ?, duration_ms = ?
             WHERE operation_id = ? AND status = 'running'",
            [$status->value, $now->format('Y-m-d H:i:s'), $code, $duration, $operation->id()],
        );
    }

    private function audit(int $operationId, string $event, string $result, ?User $actor = null): void
    {
        $row = $this->entities->getConnection()->fetchAssociative(
            'SELECT uuid, type, actor_type, actor_id, resource_type, resource_id, correlation_id FROM operation WHERE id = :id',
            ['id' => $operationId],
        );

        if ($row === false) {
            return;
        }

        $audit = new Event();
        $audit->setEvent($event);
        $audit->setPayload(['operation' => $row['uuid'], 'type' => $row['type']]);
        $audit->setActorType($actor ? 'user' : $row['actor_type']);
        $audit->setActorId($actor?->id() ?? ($row['actor_id'] !== null ? (int) $row['actor_id'] : null));
        $audit->setTargetType($row['resource_type'] ?? 'operation');
        $audit->setTargetId($row['resource_id'] !== null ? (int)$row['resource_id'] : null);
        $audit->setTargetLabel((string)$row['type']);
        $audit->setCorrelationId($row['correlation_id']);
        $audit->setResult($result);

        \App\Module\Panel\Service\Notifications::publish(
            $this->entities->getConnection(), $event, ['type' => $row['type']], $result,
        );
        $this->entities->persist($audit);
        $this->entities->flush();
    }
}
