<?php

declare(strict_types=1);

namespace App\Module\Docker\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Docker container kaydı — panel üzerinden oluşturulan container'lar.
 * Docker yönetim katmanı.
 */
#[ORM\Table(name: 'docker_container')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class DockerContainer
{
    use HasPublicUuid;
    use Timestamps;

    public const RESTART_NO = 'no';
    public const RESTART_ALWAYS = 'always';
    public const RESTART_UNLESS_STOPPED = 'unless-stopped';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 64, unique: true, nullable: false)]
    private ?string $name = null;

    #[ORM\Column(type: 'string', length: 64, unique: true)]
    private string $containerId;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $image = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $ports = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $env = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $volumes = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $restartPolicy = self::RESTART_NO;

    #[ORM\Column(type: 'string', length: 32, nullable: true)]
    private ?string $status = null;

    #[ORM\ManyToOne(targetEntity: Domain::class)]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'SET NULL', nullable: true)]
    private ?Domain $domain = null;

    public function __construct(string $containerId)
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $containerId)) {
            throw new \InvalidArgumentException('Invalid Docker container ID.');
        }
        $this->containerId = $containerId;
    }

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

    public function containerId(): string
    {
        return $this->containerId;
    }

    public function image(): ?string
    {
        return $this->image;
    }

    public function setImage(string $image): void
    {
        $this->image = $image;
    }

    public function ports(): ?string
    {
        return $this->ports;
    }

    public function setPorts(?string $ports): void
    {
        $this->ports = $ports;
    }

    public function env(): ?string
    {
        return $this->env;
    }

    public function setEnv(?string $env): void
    {
        $this->env = $env;
    }

    public function volumes(): ?string
    {
        return $this->volumes;
    }

    public function setVolumes(?string $volumes): void
    {
        $this->volumes = $volumes;
    }

    public function restartPolicy(): ?string
    {
        return $this->restartPolicy;
    }

    public function setRestartPolicy(string $restartPolicy): void
    {
        $this->restartPolicy = $restartPolicy;
    }

    public function status(): ?string
    {
        return $this->status;
    }

    public function setStatus(?string $status): void
    {
        $this->status = $status;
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
