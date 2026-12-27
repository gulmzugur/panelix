<?php

declare(strict_types=1);

namespace App\Module\Cloudflare\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

/**
 * Cloudflare zone bağlantısı (domain bazlı).
 */
#[ORM\Table(name: 'cloudflare_zone')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class CloudflareZone
{
    use HasPublicUuid;
    use Timestamps;

    public const SSL_MODE_OFF = 'off';
    public const SSL_MODE_FLEXIBLE = 'flexible';
    public const SSL_MODE_FULL = 'full';
    public const SSL_MODE_STRICT = 'strict';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 32, unique: true, nullable: false)]
    private ?string $zoneId = null;

    #[ORM\Column(type: 'string', length: 128, nullable: false)]
    private ?string $zoneName = null;

    #[ORM\Column(type: 'boolean')]
    private bool $alwaysUseHttps = true;

    #[ORM\Column(type: 'boolean')]
    private bool $automaticHttpsRewrites = false;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $sslMode = self::SSL_MODE_FULL;

    #[ORM\Column(type: 'boolean')]
    private bool $developmentMode = false;

    #[ORM\Column(type: 'boolean')]
    private bool $dnssecEnabled = false;

    #[ORM\OneToOne(targetEntity: Domain::class, inversedBy: 'cloudflareZone')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function zoneId(): ?string
    {
        return $this->zoneId;
    }

    public function setZoneId(string $zoneId): void
    {
        $this->zoneId = $zoneId;
    }

    public function zoneName(): ?string
    {
        return $this->zoneName;
    }

    public function setZoneName(string $zoneName): void
    {
        $this->zoneName = $zoneName;
    }

    public function alwaysUseHttps(): bool
    {
        return $this->alwaysUseHttps;
    }

    public function setAlwaysUseHttps(bool $flag): void
    {
        $this->alwaysUseHttps = $flag;
    }

    public function automaticHttpsRewrites(): bool
    {
        return $this->automaticHttpsRewrites;
    }

    public function setAutomaticHttpsRewrites(bool $flag): void
    {
        $this->automaticHttpsRewrites = $flag;
    }

    public function sslMode(): ?string
    {
        return $this->sslMode;
    }

    public function setSslMode(string $sslMode): void
    {
        $this->sslMode = $sslMode;
    }

    public function developmentMode(): bool
    {
        return $this->developmentMode;
    }

    public function setDevelopmentMode(bool $flag): void
    {
        $this->developmentMode = $flag;
    }

    public function dnssecEnabled(): bool
    {
        return $this->dnssecEnabled;
    }

    public function setDnssecEnabled(bool $flag): void
    {
        $this->dnssecEnabled = $flag;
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
