<?php

declare(strict_types=1);

namespace App\Module\Deploy\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'deployment')]
#[ORM\Index(name: 'IDX_DEPLOYMENT_DOMAIN_TIME', columns: ['domain_id', 'created_at'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Deployment
{
    use HasPublicUuid;
    use Timestamps;

    public const STATUS_QUEUED = 'queued';
    public const STATUS_CLONING = 'cloning';
    public const STATUS_BUILDING = 'building';
    public const STATUS_DEPLOYING = 'deploying';
    public const STATUS_SUCCESSFUL = 'successful';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_ROLLING_BACK = 'rolling-back';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private string $status = self::STATUS_QUEUED;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $commitHash = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $commitMessage = null;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $release = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $releaseTag = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private string $trigger = 'manual';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $log = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $duration = null;

    #[ORM\ManyToOne(targetEntity: Domain::class, inversedBy: 'deployments')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function status(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function commitHash(): ?string
    {
        return $this->commitHash;
    }

    public function setCommitHash(?string $commitHash): void
    {
        $this->commitHash = $commitHash;
    }

    public function commitMessage(): ?string
    {
        return $this->commitMessage;
    }

    public function setCommitMessage(?string $commitMessage): void
    {
        $this->commitMessage = $commitMessage;
    }

    public function release(): ?string
    {
        return $this->release;
    }

    public function setRelease(?string $release): void
    {
        $this->release = $release;
    }

    public function revision(): ?string
    {
        return $this->releaseTag !== null ? 'refs/tags/'.$this->releaseTag : $this->commitHash;
    }

    public function releaseTag(): ?string
    {
        return $this->releaseTag;
    }

    public function setReleaseTag(?string $releaseTag): void
    {
        $this->releaseTag = $releaseTag;
    }

    public function trigger(): ?string
    {
        return $this->trigger;
    }

    public function setTrigger(string $trigger): void
    {
        $this->trigger = $trigger;
    }

    public function log(): ?string
    {
        return $this->log;
    }

    public function appendLog(string $line): void
    {
        $this->log = ($this->log ?? '') . $line . PHP_EOL;
    }

    public function setLog(?string $log): void
    {
        $this->log = $log;
    }

    public function duration(): ?int
    {
        return $this->duration;
    }

    public function setDuration(?int $duration): void
    {
        $this->duration = $duration;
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
