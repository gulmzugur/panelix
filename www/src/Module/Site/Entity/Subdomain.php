<?php

declare(strict_types=1);

namespace App\Module\Site\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'subdomain')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Subdomain
{
    use HasPublicUuid;
    use Timestamps;

    public const TYPE_APPLICATION = 'application';
    public const TYPE_STATIC = 'static';
    public const TYPE_REDIRECT = 'redirect';
    public const TYPE_REVERSE_PROXY = 'reverse-proxy';
    public const TYPE_MAIL = 'mail';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 128, unique: true, nullable: false)]
    private ?string $host = null;

    #[ORM\Column(type: 'string', length: 32, nullable: false)]
    private string $type = self::TYPE_APPLICATION;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $rootDirectory = null;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $runtimeVersion = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $redirectUrl = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $reverseProxyUrl = null;

    #[ORM\Column(type: 'boolean')]
    private bool $httpToHttps = true;

    #[ORM\Column(type: 'boolean')]
    private bool $active = true;

    #[ORM\ManyToOne(targetEntity: Domain::class, inversedBy: 'subdomains')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function host(): ?string
    {
        return $this->host;
    }

    public function setHost(string $host): void
    {
        $this->host = $host;
    }

    public function type(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function root(): ?string
    {
        return $this->rootDirectory;
    }

    public function setRootDirectory(?string $rootDirectory): void
    {
        $this->rootDirectory = $rootDirectory;
    }

    public function runtimeVersion(): ?string
    {
        return $this->runtimeVersion;
    }

    public function setRuntimeVersion(?string $runtimeVersion): void
    {
        $this->runtimeVersion = $runtimeVersion;
    }

    public function redirectUrl(): ?string
    {
        return $this->redirectUrl;
    }

    public function setRedirectUrl(?string $redirectUrl): void
    {
        $this->redirectUrl = $redirectUrl;
    }

    public function proxy(): ?string
    {
        return $this->reverseProxyUrl;
    }

    public function setReverseProxyUrl(?string $reverseProxyUrl): void
    {
        $this->reverseProxyUrl = $reverseProxyUrl;
    }

    public function httpToHttps(): bool
    {
        return $this->httpToHttps;
    }

    public function setHttpToHttps(bool $flag): void
    {
        $this->httpToHttps = $flag;
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function setActive(bool $flag): void
    {
        $this->active = $flag;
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
