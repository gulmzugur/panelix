<?php

declare(strict_types=1);

namespace App\Module\Operation\Entity;

use App\Module\Operation\Status;
use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;

/**
 * Operasyon deneme kaydı — her çalıştırma (ilk deneme + retry + lease kurtarma) bir satır.
 */
#[ORM\Table(name: 'operation_attempt')]
#[ORM\UniqueConstraint(name: 'UNIQ_OP_ATTEMPT_OPERATION', columns: ['operation_id', 'attempt_no'])]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Attempt
{
    use HasPublicUuid;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Operation::class)]
    #[ORM\JoinColumn(name: 'operation_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private Operation $operation;

    #[ORM\Column(name: 'attempt_no', type: 'integer', nullable: false)]
    private int $attemptNo;

    #[ORM\Column(type: 'string', length: 16, nullable: false, enumType: Status::class)]
    private Status $status;

    #[ORM\Column(name: 'error_code', type: 'string', length: 64, nullable: true)]
    private ?string $errorCode = null;

    #[ORM\Column(name: 'duration_ms', type: 'integer', nullable: true)]
    private ?int $durationMs = null;

    #[ORM\Column(name: 'started_at', type: 'datetime', nullable: false)]
    private ?\DateTimeInterface $startedAt = null;

    #[ORM\Column(name: 'finished_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $finishedAt = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function operation(): Operation
    {
        return $this->operation;
    }

    public function setOperation(Operation $operation): void
    {
        $this->operation = $operation;
    }

    public function attemptNo(): int
    {
        return $this->attemptNo;
    }

    public function setAttemptNo(int $attemptNo): void
    {
        $this->attemptNo = $attemptNo;
    }

    public function status(): Status
    {
        return $this->status;
    }

    public function setStatus(Status $status): void
    {
        $this->status = $status;
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    public function setErrorCode(?string $errorCode): void
    {
        $this->errorCode = $errorCode;
    }

    public function durationMs(): ?int
    {
        return $this->durationMs;
    }

    public function setDurationMs(?int $durationMs): void
    {
        $this->durationMs = $durationMs;
    }

    public function started(): ?\DateTimeInterface
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeInterface $startedAt): void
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
