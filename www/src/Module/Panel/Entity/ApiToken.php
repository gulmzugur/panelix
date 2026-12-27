<?php

declare(strict_types=1);

namespace App\Module\Panel\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Security\Api\Scope;
use Doctrine\ORM\Mapping as ORM;

/**
 * Panel API token'ları (API erişimi).
 * ApiTokenAuthenticator X-API-KEY header'ını bu tabloya bakarak çözer;
 * expiresAt boşsa süresizdir, lastUsedAt her istekte güncellenir.
 */
#[ORM\Table(name: 'api_token')]
#[ORM\UniqueConstraint(name: 'UNIQ_API_TOKEN_TOKEN', columns: ['token'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class ApiToken
{
    use HasPublicUuid;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(type: 'string', length: 190, nullable: false)]
    private ?string $token = null;

    #[ORM\Column(length: 14, nullable: true)]
    private ?string $prefix = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $encrypted = null;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $description = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $expiresAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastUsedAt = null;

    /** @var list<string>|null Null kullanıcının yetkilerini devralır, boş liste erişimi kapatır. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $scopes = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $revokedAt = null;

    #[ORM\ManyToOne(targetEntity: 'User')]
    private ?User $user = null;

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

    public function token(): ?string
    {
        return $this->token;
    }

    public function setToken(string $token): void
    {
        $this->token = $token;
    }

    public function storeCopy(string $prefix, string $encrypted): void
    {
        $this->prefix = $prefix;
        $this->encrypted = $encrypted;
    }

    public function prefix(): ?string
    {
        return $this->prefix;
    }

    public function encrypted(): ?string
    {
        return $this->encrypted;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function expires(): ?\DateTimeInterface
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTimeInterface $expiresAt): void
    {
        $this->expiresAt = $expiresAt;
    }

    public function lastUsed(): ?\DateTimeInterface
    {
        return $this->lastUsedAt;
    }

    public function setLastUsedAt(?\DateTimeInterface $lastUsedAt): void
    {
        $this->lastUsedAt = $lastUsedAt;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): void
    {
        $this->user = $user;
    }

    /**
     * @return list<string>|null
     */
    public function scopes(): ?array
    {
        return $this->scopes;
    }

    /**
     * @param list<string>|null $scopes
     */
    public function setScopes(?array $scopes): void
    {
        foreach ($scopes ?? [] as $scope) {
            if (!is_string($scope) || !Scope::valid($scope)) {
                throw new \InvalidArgumentException('Allowed scopes are read, write and admin.');
            }
        }

        $this->scopes = $scopes;
    }

    /**
     * Kapsam hiyerarşisi: admin > write > read. Token'ın kapsamı istenen
     * yetenekte (veya üstünde) mi?
     */
    public function grants(string $scope): bool
    {
        return Scope::allows($this->scopes, $scope);
    }

    public function revoked(): bool
    {
        return $this->revokedAt !== null;
    }

    public function revoke(): void
    {
        $this->encrypted = null;
        $this->revokedAt ??= new \DateTime('now');
    }

    public function revokedAt(): ?\DateTimeInterface
    {
        return $this->revokedAt;
    }

    /**
     * Persist öncesi timestamp alanlarını doldurur.
     */
    #[ORM\PrePersist]
    public function prePersist(): void
    {
        $this->createdAt = new \DateTime('now');
        $this->updatedAt = new \DateTime('now');
    }

    /**
     * Update öncesi updatedAt alanını günceller.
     */
    #[ORM\PreUpdate]
    public function preUpdate(): void
    {
        $this->updatedAt = new \DateTime('now');
    }
}