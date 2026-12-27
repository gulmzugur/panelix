<?php

declare(strict_types=1);

namespace App\Module\Database\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use App\Shared\Service\Crypto;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'database_server')]
#[ORM\UniqueConstraint(name: 'host_user_name_idx', columns: ['host', 'user_name'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class DatabaseServer
{
    use HasPublicUuid;
    use Timestamps;

    public const ENGINE_MYSQL = 'Mysql';
    public const ENGINE_MARIADB = 'MariaDB';
    public const ENGINE_POSTGRESQL = 'PostgreSQL';
    public const ENGINE_MONGODB = 'MongoDB';

    public const DEFAULT_PORT = 3306;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = false;

    #[ORM\Column(type: 'boolean')]
    private bool $isDefault = false;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $engine = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $version = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $host = null;

    #[ORM\Column(type: 'integer', nullable: false)]
    private int $port = self::DEFAULT_PORT;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $userName = null;

    #[ORM\Column(type: 'text', nullable: false)]
    private ?string $password = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function active(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $flag): void
    {
        $this->isActive = $flag;
    }

    public function default(): bool
    {
        return $this->isDefault;
    }

    public function setIsDefault(bool $flag): void
    {
        $this->isDefault = $flag;
    }

    public function engine(): ?string
    {
        return $this->engine;
    }

    public function setEngine(string $engine): void
    {
        $this->engine = $engine;
    }

    public function version(): ?string
    {
        return $this->version;
    }

    public function setVersion(string $version): void
    {
        $this->version = $version;
    }

    public function host(): ?string
    {
        return $this->host;
    }

    public function setHost(string $host): void
    {
        $this->host = $host;
    }

    public function port(): ?int
    {
        return $this->port;
    }

    public function setPort(int $port): void
    {
        $this->port = $port;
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
}
