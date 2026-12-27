<?php

declare(strict_types=1);

namespace App\Module\WebServer\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'blocked_bot')]
#[ORM\UniqueConstraint(name: 'UNIQ_BLOCKED_BOT_DOMAIN_NAME', columns: ['domain_id', 'bot_name'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class BlockedBot
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 128, nullable: false)]
    private ?string $botName = null;

    #[ORM\ManyToOne(targetEntity: Domain::class, inversedBy: 'blockedBots')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function botName(): ?string
    {
        return $this->botName;
    }

    public function setBotName(string $botName): void
    {
        $this->botName = $botName;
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
