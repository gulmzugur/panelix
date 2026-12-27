<?php

declare(strict_types=1);

namespace App\Module\WebServer\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'basic_auth')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class BasicAuth
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $userName = null;

    #[ORM\Column(type: 'text', nullable: false)]
    private ?string $password = null;

    #[ORM\OneToOne(targetEntity: Domain::class, mappedBy: 'basicAuth')]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function user(): ?string
    {
        return $this->userName;
    }

    public function setUserName(string $userName): void
    {
        $this->userName = $userName;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
    }

    public function plain(): ?string
    {
        try {
            return \App\Shared\Service\Crypto::decrypt($this->password);
        } catch (\Exception $e) {
            return null;
        }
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
        if ($previous?->basicAuth() === $this) {
            $previous->setBasicAuth(null);
        }
        if (null !== $domain && $domain->basicAuth() !== $this) {
            $domain->setBasicAuth($this);
        }
    }
}
