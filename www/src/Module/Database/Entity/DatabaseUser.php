<?php

declare(strict_types=1);

namespace App\Module\Database\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use App\Shared\Service\Crypto;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'database_user')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class DatabaseUser
{
    use HasPublicUuid;
    use Timestamps;

    public const PERMISSIONS_READ_WRITE = 'rw';
    public const PERMISSIONS_READ_ONLY = 'ro';

    public const PATTERN = '/^[a-zA-Z][a-zA-Z0-9_]{0,31}$/D';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Database::class, inversedBy: 'users')]
    #[ORM\JoinColumn(name: 'database_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Database $database = null;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: self::PATTERN)]
    #[ORM\Column(type: 'string', length: 255, unique: true, nullable: false)]
    private ?string $userName = null;

    #[ORM\Column(type: 'text', nullable: false)]
    private ?string $password = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private string $permissions = self::PERMISSIONS_READ_WRITE;

    public function id(): ?int
    {
        return $this->id;
    }

    public function database(): ?Database
    {
        return $this->database;
    }

    public function setDatabase(?Database $database): void
    {
        $this->database = $database;
    }

    public function user(): ?string
    {
        return $this->userName;
    }

    public function setUserName(string $userName): void
    {
        $this->userName = $userName;
    }

    public function setPassword(string $plainPassword): void
    {
        $this->password = Crypto::encrypt($plainPassword);
    }

    public function plain(): ?string
    {
        if (null === $this->password) {
            return null;
        }

        try {
            return Crypto::decrypt($this->password);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function permissions(): ?string
    {
        return $this->permissions;
    }

    public function setPermissions(string $permissions): void
    {
        $this->permissions = $permissions;
    }
}
