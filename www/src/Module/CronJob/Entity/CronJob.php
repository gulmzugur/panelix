<?php

declare(strict_types=1);

namespace App\Module\CronJob\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'cron_job')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class CronJob
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private ?string $minute = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private ?string $hour = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private ?string $dayOfMonth = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private ?string $month = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private ?string $dayOfWeek = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'text', nullable: false)]
    private ?string $command = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastExecution = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notificationEmail = null;

    #[ORM\ManyToOne(targetEntity: Domain::class, inversedBy: 'cronJobs')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    /** @return array{minute: ?string, hour: ?string, dayOfMonth: ?string, month: ?string, dayOfWeek: ?string} */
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

    public function setSchedule(string $minute, string $hour, string $dayOfMonth, string $month, string $dayOfWeek): void
    {
        $this->minute = $minute;
        $this->hour = $hour;
        $this->dayOfMonth = $dayOfMonth;
        $this->month = $month;
        $this->dayOfWeek = $dayOfWeek;
    }

    public function minute(): ?string
    {
        return $this->minute;
    }

    public function hour(): ?string
    {
        return $this->hour;
    }

    public function dom(): ?string
    {
        return $this->dayOfMonth;
    }

    public function month(): ?string
    {
        return $this->month;
    }

    public function dow(): ?string
    {
        return $this->dayOfWeek;
    }

    public function command(): ?string
    {
        return $this->command;
    }

    public function setCommand(string $command): void
    {
        $this->command = $command;
    }

    public function active(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $flag): void
    {
        $this->isActive = $flag;
    }

    public function lastExecution(): ?\DateTimeInterface
    {
        return $this->lastExecution;
    }

    public function setLastExecution(?\DateTimeInterface $lastExecution): void
    {
        $this->lastExecution = $lastExecution;
    }

    public function notificationEmail(): ?string
    {
        return $this->notificationEmail;
    }

    public function setNotificationEmail(?string $notificationEmail): void
    {
        $this->notificationEmail = $notificationEmail;
    }

    public function domain(): ?Domain
    {
        return $this->domain;
    }

    public function setDomain(?Domain $domain): void
    {
        $this->domain = $domain;
    }
}
