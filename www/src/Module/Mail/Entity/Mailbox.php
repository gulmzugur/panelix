<?php

declare(strict_types=1);

namespace App\Module\Mail\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Postfix/Dovecot virtual mailbox tablosu.
 * password_hash: {BLF-CRYPT}$2y$... (Dovecot default_pass_scheme = BLF-CRYPT)
 */
#[ORM\Table(name: 'mailbox')]
#[ORM\UniqueConstraint(name: 'UNIQ_MAILBOX_DOMAIN_LOCAL_PART', columns: ['mail_domain_id', 'local_part'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Mailbox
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
    private ?string $localPart = null;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $passwordHash = null;

    #[ORM\Column(type: 'boolean')]
    private bool $active = true;

    #[ORM\Column(type: 'bigint', nullable: false)]
    private int $quotaBytes = 0;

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

    public function localPart(): ?string
    {
        return $this->localPart;
    }

    public function setLocalPart(string $localPart): void
    {
        $this->localPart = $localPart;
    }

    public function email(): string
    {
        return $this->localPart . '@' . ($this->mailDomain ? $this->mailDomain->domain() : '');
    }

    public function passwordHash(): ?string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function setActive(bool $flag): void
    {
        $this->active = $flag;
    }

    public function quotaBytes(): int
    {
        return (int)$this->quotaBytes;
    }

    public function setQuotaBytes(int $quotaBytes): void
    {
        $this->quotaBytes = $quotaBytes;
    }
}
