<?php

declare(strict_types=1);

namespace App\Module\Ssl\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'certificate')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Certificate
{
    use HasPublicUuid;
    use Timestamps;

    public const TYPE_LETS_ENCRYPT = 'lets-encrypt';
    public const TYPE_SELF_SIGNED = 'self-signed';
    public const TYPE_CUSTOM = 'custom';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $type = self::TYPE_LETS_ENCRYPT;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $name = null;

    #[ORM\Column(type: 'json')]
    private array $domains = [];

    #[ORM\Column(type: 'boolean')]
    private bool $autoRenew = false;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $validUntil = null;

    #[ORM\ManyToOne(targetEntity: Domain::class, inversedBy: 'certificates')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    #[ORM\OneToOne(targetEntity: Domain::class, mappedBy: 'activeCertificate')]
    private ?Domain $domainActive = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function name(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function domains(): array
    {
        return $this->domains;
    }

    public function setDomains(array $domains): void
    {
        $this->domains = $domains;
    }

    public function autoRenew(): bool
    {
        return $this->autoRenew;
    }

    public function setAutoRenew(bool $flag): void
    {
        $this->autoRenew = $flag;
    }

    public function validUntil(): ?\DateTimeInterface
    {
        return $this->validUntil;
    }

    public function setValidUntil(?\DateTimeInterface $validUntil): void
    {
        $this->validUntil = $validUntil;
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
