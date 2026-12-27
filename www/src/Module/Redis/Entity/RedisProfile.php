<?php

declare(strict_types=1);

namespace App\Module\Redis\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'redis_profile')]
#[ORM\UniqueConstraint(name: 'redis_profile_name', columns: ['domain_id', 'name'])]
class RedisProfile
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $name;

    #[ORM\Column(length: 80)]
    private string $username;

    #[ORM\Column(type: 'integer')]
    private int $databaseIndex;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $credential = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Domain::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Domain $domain,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function domain(): Domain
    {
        return $this->domain;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function username(): string
    {
        return $this->username;
    }

    public function databaseIndex(): int
    {
        return $this->databaseIndex;
    }

    public function configure(string $name, string $username, int $database, ?string $credential): void
    {
        $this->name = $name;
        $this->username = $username;
        $this->databaseIndex = $database;
        $this->credential = $credential;
    }

    public function credential(): ?string
    {
        return $this->credential;
    }
}
