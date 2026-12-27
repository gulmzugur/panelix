<?php

declare(strict_types=1);

namespace App\Module\Deploy\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Git deploy yapılandırması (domain bazlı).
 */
#[ORM\Table(name: 'deploy_settings')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class DeploySettings
{
    use HasPublicUuid;
    use Timestamps;

    public const PROVIDER_GITHUB = 'github';
    public const PROVIDER_GITLAB = 'gitlab';
    public const PROVIDER_MANUAL = 'manual';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $provider = self::PROVIDER_MANUAL;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $repositoryUrl = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $usePanelCredentials = false;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $branch = 'main';

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $webhookSecret = null;

    #[ORM\Column(type: 'boolean')]
    private bool $autoDeployEnabled = false;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $buildCommand = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $releaseDirectory = 'releases';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $envVars = null;

    #[ORM\Column(type: 'integer', options: ['default' => 5])]
    private int $keepReleases = 5;

    #[ORM\OneToOne(targetEntity: Domain::class, inversedBy: 'deploySettings')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    public function usePanelCredentials(): bool
    {
        return $this->usePanelCredentials && $this->supportsPanelCredentials();
    }

    public function supportsPanelCredentials(): bool
    {
        return in_array($this->provider, ['github', 'gitlab'], true)
            && preg_match('~^https://'.$this->provider.'\.com/(?:[a-zA-Z0-9_-][a-zA-Z0-9_.-]*/)+[a-zA-Z0-9_-][a-zA-Z0-9_.-]*$~D', (string) $this->repositoryUrl) === 1;
    }

    public function setUsePanelCredentials(bool $enabled): void
    {
        if ($enabled && !$this->supportsPanelCredentials()) {
            throw new \InvalidArgumentException('Geçersiz sağlayıcı adresi.');
        }
        $this->usePanelCredentials = $enabled;
    }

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
        if ($this->provider !== $provider) {
            $this->usePanelCredentials = false;
        }
        $this->provider = $provider;
    }

    public function repositoryUrl(): ?string
    {
        return $this->repositoryUrl;
    }

    public function setRepositoryUrl(?string $repositoryUrl): void
    {
        if ($this->repositoryUrl !== $repositoryUrl) {
            $this->usePanelCredentials = false;
        }
        $this->repositoryUrl = $repositoryUrl;
    }

    public function branch(): ?string
    {
        return $this->branch;
    }

    public function setBranch(?string $branch): void
    {
        $this->branch = $branch;
    }

    public function webhookSecret(): ?string
    {
        return $this->webhookSecret;
    }

    public function setWebhookSecret(?string $webhookSecret): void
    {
        $this->webhookSecret = $webhookSecret;
    }

    public function autoDeployEnabled(): bool
    {
        return $this->autoDeployEnabled;
    }

    public function setAutoDeployEnabled(bool $flag): void
    {
        $this->autoDeployEnabled = $flag;
    }

    public function buildCommand(): ?string
    {
        return $this->buildCommand;
    }

    public function setBuildCommand(?string $buildCommand): void
    {
        $this->buildCommand = $buildCommand;
    }

    public function releaseDirectory(): ?string
    {
        return $this->releaseDirectory;
    }

    public function setReleaseDirectory(?string $releaseDirectory): void
    {
        $this->releaseDirectory = $releaseDirectory;
    }

    public function envVars(): ?string
    {
        return $this->envVars;
    }

    public function setEnvVars(?string $envVars): void
    {
        $this->envVars = $envVars;
    }

    public function keepReleases(): int
    {
        return $this->keepReleases;
    }

    public function setKeepReleases(int $keepReleases): void
    {
        $this->keepReleases = $keepReleases;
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
