<?php

declare(strict_types=1);

namespace App\Module\Backup\Entity;

use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;

/**
 * Backup planı çalıştırma kaydı — plan geçmişi. Dosya listesi JSON olarak tutulur.
 */
#[ORM\Table(name: 'backup_plan_run')]
#[ORM\Index(name: 'IDX_BACKUP_RUN_PLAN_TIME', columns: ['plan_id', 'started_at'])]
#[ORM\Index(name: 'ix_backup_plan_run_started_at', columns: ['started_at'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class BackupPlanRun
{
    use HasPublicUuid;

    const STATUS_RUNNING = 'running';
    const STATUS_SUCCESS = 'success';
    const STATUS_FAILED = 'failed';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'datetime')]
    private $startedAt;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private $finishedAt;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private $status = self::STATUS_RUNNING;

    #[ORM\Column(type: 'text', nullable: true)]
    private $message;

    /**
     * Üretilen/taşınan backup dosyaları (json).
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private $files = [];

    #[ORM\Column(type: 'bigint', nullable: false)]
    private $duration = 0;

    #[ORM\ManyToOne(targetEntity: 'BackupPlan')]
    #[ORM\JoinColumn(name: 'plan_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private $plan;

    public function id(): ?int
    {
        return $this->id;
    }

    public function startedAt(): ?\DateTimeInterface
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeInterface $startedAt): void
    {
        $this->startedAt = $startedAt;
    }

    public function finishedAt(): ?\DateTimeInterface
    {
        return $this->finishedAt;
    }

    public function setFinishedAt(?\DateTimeInterface $finishedAt): void
    {
        $this->finishedAt = $finishedAt;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): void
    {
        $this->message = $message;
    }

    public function files(): array
    {
        return $this->files ?? [];
    }

    public function setFiles(array $files): void
    {
        $this->files = $files;
    }

    public function duration(): int
    {
        return (int) $this->duration;
    }

    public function setDuration(int $duration): void
    {
        $this->duration = $duration;
    }

    public function plan(): ?BackupPlan
    {
        return $this->plan;
    }

    public function setPlan(?BackupPlan $plan): void
    {
        $this->plan = $plan;
    }

    #[ORM\PrePersist]
    public function prePersist()
    {
        if ($this->startedAt === null) {
            $this->startedAt = new \DateTime('now');
        }
    }
}
