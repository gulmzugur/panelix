<?php

declare(strict_types=1);

namespace App\Module\Supervisor\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Supervisor process tanımı — domain kullanıcısı altında çalışır.
 */
#[ORM\Table(name: 'supervisor_process')]
#[ORM\UniqueConstraint(name: 'supervisor_process_name', columns: ['domain_id', 'name'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class SupervisorProcess
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 128, nullable: false)]
    private ?string $name = null;

    #[ORM\Column(type: 'text', nullable: false)]
    private ?string $command = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $workingDirectory = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $userName = null;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $numProcs = 1;

    #[ORM\Column(type: 'boolean')]
    private bool $autoStart = true;

    #[ORM\Column(type: 'boolean')]
    private bool $autoRestart = true;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $stopTimeout = 10;

    #[ORM\ManyToOne(targetEntity: Domain::class, inversedBy: 'supervisorProcesses')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function name(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function command(): ?string
    {
        return $this->command;
    }

    public function setCommand(string $command): void
    {
        $this->command = $command;
    }

    public function workdir(): ?string
    {
        return $this->workingDirectory;
    }

    public function setWorkingDirectory(?string $workingDirectory): void
    {
        $this->workingDirectory = $workingDirectory;
    }

    public function user(): ?string
    {
        return $this->userName;
    }

    public function setUserName(string $userName): void
    {
        $this->userName = $userName;
    }

    public function numProcs(): ?int
    {
        return $this->numProcs;
    }

    public function setNumProcs(int $numProcs): void
    {
        $this->numProcs = $numProcs;
    }

    public function autoStart(): bool
    {
        return $this->autoStart;
    }

    public function setAutoStart(bool $flag): void
    {
        $this->autoStart = $flag;
    }

    public function autoRestart(): bool
    {
        return $this->autoRestart;
    }

    public function setAutoRestart(bool $flag): void
    {
        $this->autoRestart = $flag;
    }

    public function stopTimeout(): ?int
    {
        return $this->stopTimeout;
    }

    public function setStopTimeout(int $stopTimeout): void
    {
        $this->stopTimeout = $stopTimeout;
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
