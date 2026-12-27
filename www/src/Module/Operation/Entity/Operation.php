<?php

declare(strict_types=1);

namespace App\Module\Operation\Entity;

use App\Module\Operation\Status;
use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;

/**
 * Merkezi operasyon kuyruğu kaydı.
 * Uzun süren işler (yedek, restore, deploy, kurulum, SSL, runtime değişimi) bu
 * kayıt üzerinden yürür; worker lease ile çeker, attempts deneme geçmişini tutar.
 * operation_key tekil — aynı işin iki kez başlatılmasını engelleyen idempotency anahtarı.
 */
#[ORM\Table(name: 'operation')]
#[ORM\Index(name: 'IDX_OPERATION_STATUS', columns: ['status', 'lease_expires_at'])]
#[ORM\Index(name: 'IDX_OPERATION_QUEUE', columns: ['status', 'created_at', 'id'])]
#[ORM\Index(name: 'IDX_OPERATION_HISTORY', columns: ['created_at', 'id'])]
#[ORM\Index(name: 'IDX_OPERATION_RESOURCE', columns: ['resource_type', 'resource_id'])]
#[ORM\Index(name: 'IDX_OPERATION_ACCOUNT', columns: ['account_id'])]
#[ORM\UniqueConstraint(name: 'UNIQ_OPERATION_KEY', columns: ['operation_key'])]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Operation
{
    use HasPublicUuid;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'operation_key', type: 'string', length: 64, nullable: false)]
    private string $key;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private string $type;

    #[ORM\Column(type: 'string', length: 16, nullable: false, enumType: Status::class)]
    private Status $status = Status::QUEUED;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $stage = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $progress = null;

    #[ORM\Column(name: 'actor_type', type: 'string', length: 16, nullable: false)]
    private string $actorType = 'system';

    #[ORM\Column(name: 'actor_id', type: 'integer', nullable: true)]
    private ?int $actorId = null;

    #[ORM\Column(name: 'account_id', type: 'integer', nullable: true)]
    private ?int $accountId = null;

    #[ORM\Column(name: 'resource_type', type: 'string', length: 32, nullable: true)]
    private ?string $resourceType = null;

    #[ORM\Column(name: 'resource_id', type: 'integer', nullable: true)]
    private ?int $resourceId = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $payload = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $output = null;

    #[ORM\Column(name: 'error_code', type: 'string', length: 64, nullable: true)]
    private ?string $errorCode = null;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $retries = 0;

    #[ORM\Column(name: 'max_retries', type: 'integer', nullable: false)]
    private int $maxRetries = 0;

    #[ORM\Column(type: 'boolean', nullable: false)]
    private bool $cancellable = false;

    #[ORM\Column(name: 'lease_owner', type: 'string', length: 64, nullable: true)]
    private ?string $leaseOwner = null;

    #[ORM\Column(name: 'lease_expires_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $leaseExpiresAt = null;

    #[ORM\Column(name: 'correlation_id', type: 'string', length: 64, nullable: true)]
    private ?string $correlationId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime', nullable: false)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'started_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $startedAt = null;

    #[ORM\Column(name: 'finished_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $finishedAt = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function setKey(string $key): void
    {
        $this->key = $key;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function status(): Status
    {
        return $this->status;
    }

    public function setStatus(Status $status): void
    {
        $this->status = $status;
    }

    public function stage(): ?string
    {
        return $this->stage;
    }

    public function setStage(?string $stage): void
    {
        $this->stage = $stage;
    }

    public function progress(): ?int
    {
        return $this->progress;
    }

    public function setProgress(?int $progress): void
    {
        $this->progress = $progress;
    }

    public function actorType(): string
    {
        return $this->actorType;
    }

    public function setActorType(string $actorType): void
    {
        $this->actorType = $actorType;
    }

    public function actorId(): ?int
    {
        return $this->actorId;
    }

    public function setActorId(?int $actorId): void
    {
        $this->actorId = $actorId;
    }

    public function account(): ?int
    {
        return $this->accountId;
    }

    public function setAccount(?int $accountId): void
    {
        $this->accountId = $accountId;
    }

    public function resourceType(): ?string
    {
        return $this->resourceType;
    }

    public function setResourceType(?string $resourceType): void
    {
        $this->resourceType = $resourceType;
    }

    public function resourceId(): ?int
    {
        return $this->resourceId;
    }

    public function setResourceId(?int $resourceId): void
    {
        $this->resourceId = $resourceId;
    }

    public function payload(): array
    {
        return $this->payload ?? [];
    }

    public function setPayload(?array $payload): void
    {
        $this->payload = $payload;
    }

    public function output(): ?string
    {
        return $this->output;
    }

    public function setOutput(?string $output): void
    {
        $this->output = $output;
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    public function setErrorCode(?string $errorCode): void
    {
        $this->errorCode = $errorCode;
    }

    public function retries(): int
    {
        return $this->retries;
    }

    public function setRetries(int $retries): void
    {
        $this->retries = $retries;
    }

    public function maxRetries(): int
    {
        return $this->maxRetries;
    }

    public function setMaxRetries(int $maxRetries): void
    {
        $this->maxRetries = $maxRetries;
    }

    public function cancellable(): bool
    {
        return $this->cancellable;
    }

    public function setCancellable(bool $cancellable): void
    {
        $this->cancellable = $cancellable;
    }

    public function leaseOwner(): ?string
    {
        return $this->leaseOwner;
    }

    public function setLeaseOwner(?string $leaseOwner): void
    {
        $this->leaseOwner = $leaseOwner;
    }

    public function leaseExpires(): ?\DateTimeInterface
    {
        return $this->leaseExpiresAt;
    }

    public function setLeaseExpiresAt(?\DateTimeInterface $leaseExpiresAt): void
    {
        $this->leaseExpiresAt = $leaseExpiresAt;
    }

    public function correlation(): ?string
    {
        return $this->correlationId;
    }

    public function setCorrelation(?string $correlationId): void
    {
        $this->correlationId = $correlationId;
    }

    public function created(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function started(): ?\DateTimeInterface
    {
        return $this->startedAt;
    }

    public function setStartedAt(?\DateTimeInterface $startedAt): void
    {
        $this->startedAt = $startedAt;
    }

    public function finished(): ?\DateTimeInterface
    {
        return $this->finishedAt;
    }

    public function setFinishedAt(?\DateTimeInterface $finishedAt): void
    {
        $this->finishedAt = $finishedAt;
    }
}
