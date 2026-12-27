<?php

declare(strict_types=1);

namespace App\Module\Mail\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Postfix/Dovecot virtual domain tablosu — panel DB'sinde (SQLite panelix.sqlite3) tutulur,
 * postfix/dovecot SQLite lookup'ları bu tabloyu okur.
 */
#[ORM\Table(name: 'mail_domain')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class MailDomain
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 253, unique: true, nullable: false)]
    private ?string $domain = null;

    #[ORM\Column(type: 'boolean')]
    private bool $active = true;

    public function id(): ?int
    {
        return $this->id;
    }

    public function domain(): ?string
    {
        return $this->domain;
    }

    public function setDomain(string $domain): void
    {
        $this->domain = $domain;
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
