<?php

declare(strict_types=1);

namespace App\Module\Panel\Entity;

use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'user')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use HasPublicUuid;

    public const ROLE_USER = 'ROLE_USER';
    public const ROLE_ADMIN = 'ROLE_ADMIN';
    public const ROLE_SUPER_ADMIN = 'ROLE_SUPER_ADMIN';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $updatedAt = null;

    #[Assert\NotBlank]
    #[Assert\Email]
    #[ORM\Column(type: 'string', length: 190, unique: true, nullable: false)]
    private ?string $email = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $firstName = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $lastName = null;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $password = null;

    #[ORM\Column(type: 'boolean')]
    private bool $mfaEnabled = false;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $mfaSecret = null;

    #[ORM\Column(type: 'boolean')]
    private bool $usesSoftwareToken = false;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastLogin = null;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $timezone = null;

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

    public function created(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function updated(): ?\DateTimeInterface
    {
        return $this->updatedAt;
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

    public function getRoles(): array
    {
        $roles = $this->roles;

        if (empty($roles)) {
            $roles[] = self::ROLE_USER;
        }

        return array_unique($roles);
    }

    public function setRoles(array $roles): void
    {
        $this->roles = $roles;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
    }

    public function getSalt(): ?string
    {
        return null;
    }

    public function username(): string
    {
        return (string) $this->email;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    public function mfaEnabled(): bool
    {
        return $this->mfaEnabled;
    }

    public function setMfaEnabled(bool $flag): void
    {
        $this->mfaEnabled = $flag;
    }

    public function mfaSecret(): ?string
    {
        return $this->mfaSecret;
    }

    public function setMfaSecret(?string $mfaSecret): void
    {
        $this->mfaSecret = $mfaSecret;
    }

    public function usesSoftwareToken(): bool
    {
        return $this->usesSoftwareToken;
    }

    public function setUsesSoftwareToken(bool $flag): void
    {
        $this->usesSoftwareToken = $flag;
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

    public function timezone(): ?string
    {
        return $this->timezone;
    }

    public function setTimezone(?string $timezone): void
    {
        $this->timezone = $timezone;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    /**
     * Persist öncesi timestamp alanlarını doldurur.
     */
    #[ORM\PrePersist]
    public function prePersist(): void
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    /**
     * Update öncesi updatedAt alanını günceller.
     */
    #[ORM\PreUpdate]
    public function preUpdate(): void
    {
        $this->updatedAt = new \DateTime();
    }
}
