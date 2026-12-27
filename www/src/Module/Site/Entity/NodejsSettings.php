<?php

declare(strict_types=1);

namespace App\Module\Site\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'nodejs_settings')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class NodejsSettings
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private ?string $nodejsVersion = null;

    #[ORM\Column(type: 'integer', unique: true)]
    private int $port = 3000;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $npmStartCommand = 'npm start';

    #[ORM\OneToOne(targetEntity: Domain::class, inversedBy: 'nodejsSettings')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function nodejsVersion(): ?string
    {
        return $this->nodejsVersion;
    }

    public function setNodejsVersion(string $nodejsVersion): void
    {
        $this->nodejsVersion = $nodejsVersion;
    }

    public function port(): ?int
    {
        return $this->port;
    }

    public function setPort(int $port): void
    {
        $this->port = $port;
    }

    public function npmStartCommand(): ?string
    {
        return $this->npmStartCommand;
    }

    public function setNpmStartCommand(?string $npmStartCommand): void
    {
        $this->npmStartCommand = $npmStartCommand;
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
        if ($previous?->nodejsSettings() === $this) {
            $previous->setNodejsSettings(null);
        }
        if ($domain !== null && $domain->nodejsSettings() !== $this) {
            $domain->setNodejsSettings($this);
        }
    }
}
