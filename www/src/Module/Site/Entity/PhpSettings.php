<?php

declare(strict_types=1);

namespace App\Module\Site\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'php_settings')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class PhpSettings
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 8, nullable: false)]
    private ?string $phpVersion = null;

    #[ORM\Column(type: 'integer', unique: true)]
    private ?int $poolPort = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $memoryLimit = '256M';

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $maxExecutionTime = 90;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $maxInputTime = 90;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $maxInputVars = 2000;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $postMaxSize = '100M';

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $uploadMaxFileSize = '100M';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $additionalConfiguration = null;

    #[ORM\Column(type: 'boolean', nullable: false)]
    private bool $opcacheEnable = true;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $pmMaxChildren = 250;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $pmProcessIdleTimeout = 10;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $pmMaxRequests = 100;

    #[ORM\OneToOne(targetEntity: Domain::class, inversedBy: 'phpSettings')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function phpVersion(): ?string
    {
        return $this->phpVersion;
    }

    public function setPhpVersion(string $phpVersion): void
    {
        $this->phpVersion = $phpVersion;
    }

    public function poolPort(): ?int
    {
        return $this->poolPort;
    }

    public function setPoolPort(int $poolPort): void
    {
        $this->poolPort = $poolPort;
    }

    public function memoryLimit(): ?string
    {
        return $this->memoryLimit;
    }

    public function setMemoryLimit(string $memoryLimit): void
    {
        $this->memoryLimit = $memoryLimit;
    }

    public function maxExecutionTime(): ?int
    {
        return $this->maxExecutionTime;
    }

    public function setMaxExecutionTime(int $maxExecutionTime): void
    {
        $this->maxExecutionTime = $maxExecutionTime;
    }

    public function maxInputTime(): ?int
    {
        return $this->maxInputTime;
    }

    public function setMaxInputTime(int $maxInputTime): void
    {
        $this->maxInputTime = $maxInputTime;
    }

    public function maxInputVars(): ?int
    {
        return $this->maxInputVars;
    }

    public function setMaxInputVars(int $maxInputVars): void
    {
        $this->maxInputVars = $maxInputVars;
    }

    public function postMaxSize(): ?string
    {
        return $this->postMaxSize;
    }

    public function setPostMaxSize(string $postMaxSize): void
    {
        $this->postMaxSize = $postMaxSize;
    }

    public function uploadMaxFileSize(): ?string
    {
        return $this->uploadMaxFileSize;
    }

    public function setUploadMaxFileSize(string $uploadMaxFileSize): void
    {
        $this->uploadMaxFileSize = $uploadMaxFileSize;
    }

    public function additionalConfiguration(): ?string
    {
        return $this->additionalConfiguration;
    }

    public function setAdditionalConfiguration(?string $additionalConfiguration): void
    {
        $this->additionalConfiguration = $additionalConfiguration;
    }

    public function opcacheEnable(): bool
    {
        return $this->opcacheEnable;
    }

    public function setOpcacheEnable(bool $flag): void
    {
        $this->opcacheEnable = $flag;
    }

    public function pmMaxChildren(): ?int
    {
        return $this->pmMaxChildren;
    }

    public function setPmMaxChildren(int $pmMaxChildren): void
    {
        $this->pmMaxChildren = $pmMaxChildren;
    }

    public function pmProcessIdleTimeout(): ?int
    {
        return $this->pmProcessIdleTimeout;
    }

    public function setPmProcessIdleTimeout(int $pmProcessIdleTimeout): void
    {
        $this->pmProcessIdleTimeout = $pmProcessIdleTimeout;
    }

    public function pmMaxRequests(): ?int
    {
        return $this->pmMaxRequests;
    }

    public function setPmMaxRequests(int $pmMaxRequests): void
    {
        $this->pmMaxRequests = $pmMaxRequests;
    }

    public function domain(): ?Domain
    {
        return $this->domain;
    }

    public function setDomain(?Domain $domain): void
    {
        if ($this->domain === $domain) {
            return;
        }

        $previous = $this->domain;
        $this->domain = $domain;
        if ($previous?->phpSettings() === $this) {
            $previous->setPhpSettings(null);
        }
        if ($domain !== null && $domain->phpSettings() !== $this) {
            $domain->setPhpSettings($this);
        }
    }
}
