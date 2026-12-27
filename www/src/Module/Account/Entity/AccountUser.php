<?php

declare(strict_types=1);

namespace App\Module\Account\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Account (müşteri) seviyesindeki kullanıcı — panel admin'lerinden ayrıdır.
 * UserInterface implementasyonu hesap paneline giriş için (role OWNER/MEMBER);
 * getUserIdentifier email'dir, parola panel DB'sinde tutulur.
 */
#[ORM\Table(name: 'account_user')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class AccountUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    use HasPublicUuid;
    use Timestamps;

    public const ROLE_OWNER = 'ROLE_ACCOUNT_OWNER';
    public const ROLE_ADMIN = 'ROLE_ACCOUNT_ADMIN';
    public const ROLE_DEPLOYER = 'ROLE_ACCOUNT_DEPLOYER';
    public const ROLE_VIEWER = 'ROLE_ACCOUNT_VIEWER';

    /** Legacy — eski MEMBER rolü Admin yetki kümesiyle eşdeğer tutulur. */
    public const ROLE_MEMBER = self::ROLE_ADMIN;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[Assert\NotBlank]
    #[Assert\Email]
    #[ORM\Column(type: 'string', length: 190, unique: true, nullable: false)]
    private ?string $email = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $firstName = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $lastName = null;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $password = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private string $role = self::ROLE_MEMBER;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastLogin = null;

    #[ORM\ManyToOne(targetEntity: Account::class, inversedBy: 'accountUsers')]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Account $account = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $preferences = null;

    public function preferences(): array
    {
        return $this->preferences ?? [];
    }

    public function setPreferences(array $preferences): void
    {
        $this->preferences = $preferences;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = $email;
    }

    public function firstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): void
    {
        $this->firstName = $firstName;
    }

    public function lastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): void
    {
        $this->lastName = $lastName;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
    }

    public function role(): ?string
    {
        return $this->role;
    }

    public function setRole(string $role): void
    {
        $this->role = $role;
    }

    public function getRoles(): array
    {
        return [$this->role];
    }

    public function getUserIdentifier(): string
    {
        return (string)$this->email;
    }

    public function username(): string
    {
        return (string)$this->email;
    }

    public function getSalt(): ?string
    {
        return null;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $flag): void
    {
        $this->enabled = $flag;
    }

    public function login(): ?\DateTimeInterface
    {
        return $this->lastLogin;
    }

    public function setLastLogin(?\DateTimeInterface $lastLogin): void
    {
        $this->lastLogin = $lastLogin;
    }

    public function account(): ?Account
    {
        return $this->account;
    }

    public function setAccount(?Account $account): void
    {
        $this->account = $account;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
