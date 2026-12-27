<?php

declare(strict_types=1);

namespace App\Module\Panel\Entity;

use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;

/**
 * Audit log kaydı — panel işlemleri burada izlenir.
 * Yazma yolu EventQueue (kernel.terminate'te toplu); event adları EventQueue sabitleridir.
 */
#[ORM\Table(name: 'event')]
#[ORM\Index(name: 'ix_event_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'IX_EVENT_EVENT', columns: ['event'])]
#[ORM\Index(name: 'IX_EVENT_CORRELATION', columns: ['correlation_id'])]
#[ORM\Index(name: 'IX_EVENT_TARGET', columns: ['target_type', 'target_id'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Event
{
    use HasPublicUuid;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $event = null;

    #[ORM\Column(type: 'string', length: 190, nullable: true)]
    private ?string $userName = null;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $remoteAddress = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $payload = null;

    #[ORM\Column(name: 'actor_type', type: 'string', length: 16, nullable: true)]
    private ?string $actorType = null;

    #[ORM\Column(name: 'actor_id', type: 'integer', nullable: true)]
    private ?int $actorId = null;

    #[ORM\Column(name: 'target_type', type: 'string', length: 32, nullable: true)]
    private ?string $targetType = null;

    #[ORM\Column(name: 'target_id', type: 'integer', nullable: true)]
    private ?int $targetId = null;

    #[ORM\Column(name: 'target_label', type: 'string', length: 190, nullable: true)]
    private ?string $targetLabel = null;

    #[ORM\Column(name: 'before_state', type: 'json', nullable: true)]
    private ?array $beforeState = null;

    #[ORM\Column(name: 'after_state', type: 'json', nullable: true)]
    private ?array $afterState = null;

    #[ORM\Column(name: 'correlation_id', type: 'string', length: 64, nullable: true)]
    private ?string $correlationId = null;

    #[ORM\Column(type: 'string', length: 16, nullable: true)]
    private ?string $result = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTime $createdAt = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function event(): ?string
    {
        return $this->event;
    }

    public function setEvent(string $event): void
    {
        $this->event = $event;
    }

    public function user(): ?string
    {
        return $this->userName;
    }

    public function setUserName(?string $userName): void
    {
        $this->userName = $userName;
    }

    public function remoteAddress(): ?string
    {
        return $this->remoteAddress;
    }

    public function setRemoteAddress(?string $remoteAddress): void
    {
        $this->remoteAddress = $remoteAddress;
    }

    public function payload(): ?array
    {
        return $this->payload;
    }

    public function setPayload(?array $payload): void
    {
        $this->payload = $payload;
    }

    public function actorType(): ?string
    {
        return $this->actorType;
    }

    public function setActorType(?string $actorType): void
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

    public function targetType(): ?string
    {
        return $this->targetType;
    }

    public function setTargetType(?string $targetType): void
    {
        $this->targetType = $targetType;
    }

    public function targetId(): ?int
    {
        return $this->targetId;
    }

    public function setTargetId(?int $targetId): void
    {
        $this->targetId = $targetId;
    }

    public function targetLabel(): ?string
    {
        return $this->targetLabel;
    }

    public function setTargetLabel(?string $targetLabel): void
    {
        $this->targetLabel = $targetLabel;
    }

    public function beforeState(): ?array
    {
        return $this->beforeState;
    }

    public function setBeforeState(?array $beforeState): void
    {
        $this->beforeState = $beforeState;
    }

    public function afterState(): ?array
    {
        return $this->afterState;
    }

    public function setAfterState(?array $afterState): void
    {
        $this->afterState = $afterState;
    }

    public function correlationId(): ?string
    {
        return $this->correlationId;
    }

    public function setCorrelationId(?string $correlationId): void
    {
        $this->correlationId = $correlationId;
    }

    public function result(): ?string
    {
        return $this->result;
    }

    public function setResult(?string $result): void
    {
        $this->result = $result;
    }

    public function created(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    #[ORM\PrePersist]
    public function prePersist(): void
    {
        $this->createdAt = new \DateTime();
    }
}
