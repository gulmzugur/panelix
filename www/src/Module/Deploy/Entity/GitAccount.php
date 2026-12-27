<?php

declare(strict_types=1);

namespace App\Module\Deploy\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Bağlı Git hesabı (GitHub/GitLab PAT token'ları Crypto ile şifrelenir).
 */
#[ORM\Table(name: 'git_account')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class GitAccount
{
    use HasPublicUuid;
    use Timestamps;

    public const PROVIDER_GITHUB = 'github';
    public const PROVIDER_GITLAB = 'gitlab';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $provider = self::PROVIDER_GITHUB;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $accountName = null;

    #[ORM\Column(type: 'text', nullable: false)]
    private ?string $token = null;

    #[ORM\Column(type: 'boolean')]
    private bool $connected = false;

    public function id(): ?int
    {
        return $this->id;
    }

    public function provider(): ?string
    {
        return $this->provider;
    }

    public function setProvider(string $provider): void
    {
        $this->provider = $provider;
    }

    public function accountName(): ?string
    {
        return $this->accountName;
    }

    public function setAccountName(?string $accountName): void
    {
        $this->accountName = $accountName;
    }

    public function setPlainToken(string $plainToken): void
    {
        $this->token = \App\Shared\Service\Crypto::encrypt($plainToken);
    }

    public function plainToken(): ?string
    {
        try {
            return \App\Shared\Service\Crypto::decrypt($this->token);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function connected(): bool
    {
        return $this->connected;
    }

    public function setConnected(bool $flag): void
    {
        $this->connected = $flag;
    }
}
