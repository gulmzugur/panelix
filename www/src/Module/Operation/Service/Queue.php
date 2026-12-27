<?php

declare(strict_types=1);

namespace App\Module\Operation\Service;

use App\Module\Account\Entity\AccountUser;
use App\Module\Operation\Entity\Operation;
use App\Module\Panel\Entity\User;
use App\Module\Panel\Service\EventQueue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/** Aynı işlem anahtarı ve kapsam için tek kayıt oluşturur. */
final class Queue
{
    private string $type = '';
    private string $key = '';
    private AccountUser|User|string|null $actor = null;
    private ?int $accountId = null;
    private ?string $resourceType = null;
    private ?int $resourceId = null;
    private array $payload = [];
    private bool $cancellable = false;
    private int $maxRetries = 0;
    private ?string $correlation = null;

    public function __construct(private readonly EntityManagerInterface $entities)
    {
    }

    /**
     * İş türü — kayıtlı bir Handler türü olmalı (Registry).
     */
    public function type(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    /**
     * Idempotency anahtarı — benzersiz iş başına.
     */
    public function key(string $key): self
    {
        $this->key = $key;

        return $this;
    }

    /**
     * Başlatan aktör: User / AccountUser; null = sistem.
     */
    public function actor(AccountUser|User|string|null $actor): self
    {
        $this->actor = $actor;

        return $this;
    }

    public function account(?int $accountId): self
    {
        $this->accountId = $accountId;

        return $this;
    }

    public function resource(string $type, ?int $id = null): self
    {
        $this->resourceType = $type;
        $this->resourceId = $id;

        return $this;
    }

    public function payload(array $payload): self
    {
        $this->payload = $payload;

        return $this;
    }

    public function cancellable(bool $cancellable = true): self
    {
        $this->cancellable = $cancellable;

        return $this;
    }

    public function retries(int $max): self
    {
        $this->maxRetries = $max;

        return $this;
    }

    /**
     * Audit/izleme korelasyonu — verilmezse üretilir.
     */
    public function correlation(string $id): self
    {
        $this->correlation = $id;

        return $this;
    }

    public function launch(): Operation
    {
        try {
            return $this->enqueue();
        } finally {
            $this->reset();
        }
    }

    private function enqueue(): Operation
    {
        if ('' === trim($this->type) || strlen($this->type) > 64
            || '' === trim($this->key) || strlen($this->key) > 64 || $this->maxRetries < 0
            || strlen($this->correlation ?? '') > 64 || strlen($this->resourceType ?? '') > 32) {
            throw new \InvalidArgumentException('Geçersiz işlem türü, anahtarı veya deneme sayısı.');
        }

        [$actorType, $actorId] = $this->resolve();
        $inserted = $this->entities->getConnection()->executeStatement(
            <<<'SQL'
                INSERT INTO operation (
                    uuid, operation_key, type, status, actor_type, actor_id, account_id, resource_type,
                    resource_id, payload, cancellable, retries, max_retries, correlation_id, created_at
                ) VALUES (?, ?, ?, 'queued', ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)
                ON CONFLICT(operation_key) DO NOTHING
                SQL,
            [
                Uuid::v4()->toRfc4122(), $this->key, $this->type, $actorType, $actorId, $this->accountId,
                $this->resourceType, $this->resourceId, json_encode($this->payload, JSON_THROW_ON_ERROR),
                (int) $this->cancellable, $this->maxRetries, $this->correlation ?? bin2hex(random_bytes(8)),
                (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ],
        );
        $operation = $this->entities->getRepository(Operation::class)->findOneBy(['key' => $this->key])
            ?? throw new \RuntimeException('İşlem kaydı bulunamadı.');
        if (0 === $inserted) {
            if ($operation->type() !== $this->type || $operation->account() !== $this->accountId
                || $operation->resourceType() !== $this->resourceType || $operation->resourceId() !== $this->resourceId
                || $operation->payload() !== $this->payload || $operation->cancellable() !== $this->cancellable
                || $operation->maxRetries() !== $this->maxRetries) {
                throw new \LogicException('İşlem anahtarı farklı bir görevde kullanılıyor.');
            }

            return $operation;
        }

        EventQueue::addEvent(
            EventQueue::EVENT_OPERATION_LAUNCHED,
            $this->actor instanceof User ? $this->actor : null,
            ['type' => $this->type, 'operation' => $operation->uuid()],
            null,
            [
                'actor' => $this->actor === null ? 'system' : $this->actor,
                'target' => $this->target(),
                'correlation' => $operation->correlation(),
                'result' => 'queued',
            ],
        );

        return $operation;
    }

    /**
     * @return array{0: string, 1: ?int}
     */
    private function resolve(): array
    {
        if ($this->actor === null || $this->actor === 'system') {
            return ['system', null];
        }

        if ($this->actor instanceof AccountUser) {
            if (null === $this->actor->id() || null === $this->accountId || $this->accountId !== $this->actor->account()?->id()) {
                throw new \InvalidArgumentException('İşlem hesabı kullanıcıyla eşleşmiyor.');
            }

            return ['account_user', $this->actor->id()];
        }

        if (!$this->actor instanceof User || null === $this->actor->id()) {
            throw new \InvalidArgumentException('Geçersiz işlem sahibi.');
        }

        return ['user', $this->actor->id()];
    }

    /**
     * @return array<string, mixed>
     */
    private function target(): array
    {
        if ($this->resourceType === null) {
            return ['type' => 'operation', 'id' => null, 'label' => $this->type];
        }

        return ['type' => $this->resourceType, 'id' => $this->resourceId, 'label' => $this->type];
    }

    /**
     * Builder tek seferlik — launch sonrası durum temizlenir.
     */
    private function reset(): void
    {
        $this->type = '';
        $this->key = '';
        $this->actor = null;
        $this->accountId = null;
        $this->resourceType = null;
        $this->resourceId = null;
        $this->payload = [];
        $this->cancellable = false;
        $this->maxRetries = 0;
        $this->correlation = null;
    }
}
