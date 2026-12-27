<?php

declare(strict_types=1);

namespace App\Module\Site\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'python_settings')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class PythonSettings
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private ?string $pythonVersion = null;

    #[ORM\Column(type: 'integer', unique: true)]
    private int $port = 8000;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $startCommand = 'gunicorn app:app';

    #[ORM\OneToOne(targetEntity: Domain::class, inversedBy: 'pythonSettings')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function pythonVersion(): ?string
    {
        return $this->pythonVersion;
    }

    public function setPythonVersion(string $pythonVersion): void
    {
        $this->pythonVersion = $pythonVersion;
    }

    public function port(): ?int
    {
        return $this->port;
    }

    public function setPort(int $port): void
    {
        $this->port = $port;
    }

    public function startCommand(): ?string
    {
        return $this->startCommand;
    }

    public function setStartCommand(?string $startCommand): void
    {
        $this->startCommand = $startCommand;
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
        if ($previous?->pythonSettings() === $this) {
            $previous->setPythonSettings(null);
        }
        if ($domain !== null && $domain->pythonSettings() !== $this) {
            $domain->setPythonSettings($this);
        }
    }
}
