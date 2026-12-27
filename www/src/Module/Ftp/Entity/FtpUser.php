<?php

declare(strict_types=1);

namespace App\Module\Ftp\Entity;

use App\Module\Site\Entity\Domain;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use App\Shared\Service\Crypto;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'ftp_user')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class FtpUser
{
    use HasPublicUuid;
    use Timestamps;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Domain::class, inversedBy: 'ftpUsers')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 32)]
    #[Assert\Regex(pattern: '/^[a-z][-a-z0-9_]+$/iD')]
    #[ORM\Column(type: 'string', length: 128, unique: true, nullable: false)]
    private ?string $userName = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $password = null;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $directory = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = true;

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

    public function plain(): string
    {
        return Crypto::decrypt($this->password);
    }

    public function directory(): ?string
    {
        return $this->directory;
    }

    public function setDirectory(string $directory): void
    {
        $this->directory = $directory;
    }

    public function active(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $flag): void
    {
        $this->isActive = $flag;
    }
}
