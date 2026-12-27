<?php

declare(strict_types=1);

namespace App\Module\Docker\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Docker compose projesi — panel üzerinden yönetilen compose yığınları.
 * Compose dosyaları /opt/panelix/compose/<name>/docker-compose.yml altında tutulur.
 */
#[ORM\Table(name: 'docker_compose_project')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class DockerComposeProject
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 64, unique: true, nullable: false)]
    private ?string $name = null;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $composeFile = null;

    #[ORM\Column(type: 'text', nullable: false)]
    private ?string $content = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $status = null;

    #[ORM\ManyToOne(targetEntity: Domain::class)]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'SET NULL', nullable: true)]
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

    public function composeFile(): ?string
    {
        return $this->composeFile;
    }

    public function setComposeFile(string $composeFile): void
    {
        $this->composeFile = $composeFile;
    }

    public function content(): ?string
    {
        return $this->content;
    }

    public function setContent(string $content): void
    {
        $this->content = $content;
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
