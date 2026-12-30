<?php

declare(strict_types=1);

namespace App\Module\Database\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'database')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Database
{
    use HasPublicUuid;
    use Timestamps;

    public const TYPE_MARIADB = 'mariadb';
    public const TYPE_MYSQL = 'mysql';
    public const TYPE_POSTGRESQL = 'postgresql';
    public const TYPE_MONGODB = 'mongodb';

    public const PATTERN = '/^[a-zA-Z][a-zA-Z0-9_]{0,62}$/D';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Domain::class, inversedBy: 'databases')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    /** @var Collection<int, DatabaseUser> */
    #[ORM\OneToMany(targetEntity: DatabaseUser::class, mappedBy: 'database', cascade: ['all'], orphanRemoval: true)]
    #[ORM\OrderBy(['userName' => 'ASC'])]
    private Collection $users;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: self::PATTERN)]
    #[ORM\Column(type: 'string', length: 255, unique: true, nullable: false)]
    private ?string $name = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $type = self::TYPE_MYSQL;

    #[ORM\ManyToOne(targetEntity: DatabaseServer::class)]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?DatabaseServer $databaseServer = null;

    public function __construct()
    {
        $this->users = new ArrayCollection();
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function domain(): ?Domain
    {
        return $this->domain;
    }

    public function setDomain(?Domain $domain): void
    {
        $this->domain = $domain;
    }

    public function users(): Collection
    {
        return $this->users;
    }

    public function addUser(DatabaseUser $user): void
    {
        if (!$this->users->contains($user)) {
            $this->users->add($user);
        }
        $user->setDatabase($this);
    }

    public function removeUser(DatabaseUser $user): void
    {
        if ($this->users->removeElement($user) && $user->database() === $this) {
            $user->setDatabase(null);
        }
    }

    public function name(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function type(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function server(): ?DatabaseServer
    {
        return $this->databaseServer;
    }

    public function setDatabaseServer(?DatabaseServer $databaseServer): void
    {
        $this->databaseServer = $databaseServer;
    }
}
