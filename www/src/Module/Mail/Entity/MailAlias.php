<?php

declare(strict_types=1);

namespace App\Module\Mail\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Postfix virtual alias tablosu.
 */
#[ORM\Table(name: 'mail_alias')]
#[ORM\UniqueConstraint(name: 'UNIQ_MAIL_ALIAS_DOMAIN_SOURCE', columns: ['mail_domain_id', 'source_local_part'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class MailAlias
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MailDomain::class)]
    #[ORM\JoinColumn(name: 'mail_domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?MailDomain $mailDomain = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $sourceLocalPart = null;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $destination = null;

    #[ORM\Column(type: 'boolean')]
    private bool $active = true;

    public function id(): ?int
    {
        return $this->id;
    }

    public function domain(): ?MailDomain
    {
        return $this->mailDomain;
    }

    public function setMailDomain(?MailDomain $mailDomain): void
    {
        $this->mailDomain = $mailDomain;
    }

    public function sourceLocalPart(): ?string
    {
        return $this->sourceLocalPart;
    }

    public function setSourceLocalPart(string $sourceLocalPart): void
    {
        $this->sourceLocalPart = $sourceLocalPart;
    }

    public function destination(): ?string
    {
        return $this->destination;
    }

    public function setDestination(string $destination): void
    {
        $this->destination = $destination;
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function setActive(bool $flag): void
    {
        $this->active = $flag;
    }
}
