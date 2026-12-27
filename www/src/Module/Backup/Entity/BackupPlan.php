<?php

declare(strict_types=1);

namespace App\Module\Backup\Entity;

use App\Module\Account\Entity\Account;
use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'backup_plan')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class BackupPlan
{
    use HasPublicUuid;

    public const DESTINATION_LOCAL = 'local';
    public const DESTINATION_SFTP = 'sftp';
    public const DESTINATION_S3 = 's3';

    public const SCOPE_ALL = 'all';
    public const SCOPE_ACCOUNT = 'account';
    public const SCOPE_DOMAIN = 'domain';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'datetime')]
    private $createdAt;

    #[ORM\Column(type: 'datetime')]
    private $updatedAt;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 64, unique: true, nullable: false)]
    private $name;

    #[ORM\Column(type: 'boolean')]
    private $enabled = true;

    // Zamanlama

    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private $minute = '30';

    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private $hour = '2';

    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private $dayOfMonth = '*';

    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private $month = '*';

    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private $dayOfWeek = '*';

    // Saklama sınırları

    /**
     * Domain başına tutulacak yerel backup sayısı (0 = sınırsız).
     */
    #[ORM\Column(type: 'integer', nullable: false)]
    private $keepLocal = 3;

    /**
     * Domain başına tutulacak uzak backup sayısı (0 = sınırsız).
     */
    #[ORM\Column(type: 'integer', nullable: false)]
    private $keepRemote = 3;

    // --- Scope ---

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private $scope = self::SCOPE_ALL;

    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'account_id', onDelete: 'CASCADE')]
    private ?Account $account = null;

    #[ORM\ManyToOne(targetEntity: Domain::class)]
    #[ORM\JoinColumn(name: 'domain_id', onDelete: 'CASCADE')]
    private ?Domain $site = null;

    #[ORM\ManyToOne(targetEntity: BackupTarget::class)]
    #[ORM\JoinColumn(name: 'target_id', onDelete: 'RESTRICT')]
    private ?BackupTarget $target = null;

    // Durum

    #[ORM\Column(type: 'datetime', nullable: true)]
    private $lastRunAt;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $notifyEmail;

    public function id(): ?int
    {
        return $this->id;
    }

    public function created(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function updated(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function name(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function schedule(): array
    {
        return [
            'minute' => $this->minute,
            'hour' => $this->hour,
            'dayOfMonth' => $this->dayOfMonth,
            'month' => $this->month,
            'dayOfWeek' => $this->dayOfWeek,
        ];
    }

    public function minute(): string
    {
        return $this->minute;
    }

    public function setMinute(string $minute): void
    {
        $this->minute = $minute;
    }

    public function hour(): string
    {
        return $this->hour;
    }

    public function setHour(string $hour): void
    {
        $this->hour = $hour;
    }

    public function dom(): string
    {
        return $this->dayOfMonth;
    }

    public function setDayOfMonth(string $dayOfMonth): void
    {
        $this->dayOfMonth = $dayOfMonth;
    }

    public function month(): string
    {
        return $this->month;
    }

    public function setMonth(string $month): void
    {
        $this->month = $month;
    }

    public function dow(): string
    {
        return $this->dayOfWeek;
    }

    public function setDayOfWeek(string $dayOfWeek): void
    {
        $this->dayOfWeek = $dayOfWeek;
    }

    public function keepLocal(): int
    {
        return $this->keepLocal;
    }

    public function setKeepLocal(int $keepLocal): void
    {
        $this->keepLocal = $keepLocal;
    }

    public function keepRemote(): int
    {
        return $this->keepRemote;
    }

    public function setKeepRemote(int $keepRemote): void
    {
        $this->keepRemote = $keepRemote;
    }

    public function scope(): string
    {
        return $this->scope;
    }

    public function select(Account|Domain|null $target): void
    {
        // Site taşındığında plan yeni hesaba otomatik olarak geçmez.
        if ($target instanceof Domain) {
            $this->account = $target->account() ?? throw new \InvalidArgumentException('Site bir hesaba bağlı olmalıdır.');
            $this->site = $target;
            $this->scope = self::SCOPE_DOMAIN;

            return;
        }

        $this->account = $target;
        $this->site = null;
        $this->scope = $target === null ? self::SCOPE_ALL : self::SCOPE_ACCOUNT;
    }

    public function account(): ?Account
    {
        return $this->account;
    }

    public function site(): ?Domain
    {
        return $this->site;
    }

    public function covers(Domain $site): bool
    {
        if ($this->scope === self::SCOPE_ALL) {
            return $this->account === null && $this->site === null;
        }
        if ($this->account === null || $this->account->uuid() !== $site->account()?->uuid()) {
            return false;
        }

        return match ($this->scope) {
            self::SCOPE_ACCOUNT => $this->site === null,
            self::SCOPE_DOMAIN => $this->site?->uuid() === $site->uuid(),
            default => false,
        };
    }

    public function target(): ?BackupTarget
    {
        return $this->target;
    }

    public function setTarget(?BackupTarget $target): void
    {
        $this->target = $target;
    }

    public function destination(): string
    {
        return $this->target?->destination() ?? self::DESTINATION_LOCAL;
    }

    public function sftpHost(): ?string
    {
        return $this->target?->setting('sftpHost');
    }

    public function sftpPort(): ?int
    {
        return $this->target?->setting('sftpPort');
    }

    public function sftpUser(): ?string
    {
        return $this->target?->setting('sftpUser');
    }

    public function sftpPath(): ?string
    {
        return $this->target?->setting('sftpPath');
    }

    public function s3Endpoint(): ?string
    {
        return $this->target?->setting('s3Endpoint');
    }

    public function s3Bucket(): ?string
    {
        return $this->target?->setting('s3Bucket');
    }

    public function s3Region(): ?string
    {
        return $this->target?->setting('s3Region');
    }

    public function s3AccessKey(): ?string
    {
        return $this->target?->setting('s3AccessKey');
    }

    public function s3SecretKey(): ?string
    {
        return $this->target?->setting('s3SecretKey');
    }

    public function s3PathPrefix(): ?string
    {
        return $this->target?->setting('s3PathPrefix');
    }

    public function lastRun(): ?\DateTimeInterface
    {
        return $this->lastRunAt;
    }

    public function setLastRunAt(?\DateTimeInterface $lastRunAt): void
    {
        $this->lastRunAt = $lastRunAt;
    }

    public function notifyEmail(): ?string
    {
        return $this->notifyEmail;
    }

    public function setNotifyEmail(?string $notifyEmail): void
    {
        $this->notifyEmail = $notifyEmail;
    }

    public function sftpConfigured(): bool
    {
        return $this->destination() === self::DESTINATION_SFTP;
    }

    public function s3Configured(): bool
    {
        return $this->destination() === self::DESTINATION_S3;
    }

    #[ORM\PrePersist]
    public function prePersist(): void
    {
        $this->createdAt = new \DateTime('now');
        $this->updatedAt = new \DateTime('now');
    }

    #[ORM\PreUpdate]
    public function preUpdate(): void
    {
        $this->updatedAt = new \DateTime('now');
    }
}
