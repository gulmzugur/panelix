<?php

declare(strict_types=1);

namespace App\Module\Account\Entity;

use App\Module\Site\Entity\Domain;
use App\Module\Ssh\Entity\SshUser;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Hosting hesabı (müşteri/reseller).
 * Tüm kaynak kotaları hesapta tutulur; Domain'ler hesaba bağlıdır (cascade all
 * + orphanRemoval). directory() hesap dizininin adını üretir.
 */
#[ORM\Table(name: 'account')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Account
{
    use HasPublicUuid;
    use Timestamps;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 128, nullable: false)]
    private ?string $name = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $diskQuotaBytes = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $bandwidthLimitBytes = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $cpuQuotaPercent = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $ramQuotaBytes = null;

    /** Hesaptaki tüm sitelerin toplam süreç sınırı (systemd TasksMax). */
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $maxProcesses = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $maxDomains = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $maxMailboxes = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $maxDatabases = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $maxContainers = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** @var Collection<int, Domain> */
    #[ORM\OneToMany(targetEntity: Domain::class, mappedBy: 'account', cascade: ['all'], orphanRemoval: true)]
    #[ORM\OrderBy(['domainName' => 'ASC'])]
    private Collection $domains;

    /** @var Collection<int, AccountUser> */
    #[ORM\OneToMany(targetEntity: AccountUser::class, mappedBy: 'account', cascade: ['all'], orphanRemoval: true)]
    private Collection $accountUsers;

    /** @var Collection<int, SshUser> */
    #[ORM\OneToMany(targetEntity: SshUser::class, mappedBy: 'account', cascade: ['all'], orphanRemoval: true)]
    private Collection $sshUsers;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $preferences = null;

    public function __construct()
    {
        $this->domains = new ArrayCollection();
        $this->accountUsers = new ArrayCollection();
        $this->sshUsers = new ArrayCollection();
    }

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

    public function name(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    /**
     * Site user home dizinlerinde hesap baz dizini: /home/<account>.
     * Ad dizin-güvenli slug'a çevrilir ("Acme Ltd" → "acme-ltd");
     * tümü alfasayısal dışıysa account-<id> kullanılır.
     */
    public function directory(): string
    {
        $name = strtr(mb_strtolower((string) $this->name), ['ı'=>'i','ş'=>'s','ğ'=>'g','ü'=>'u','ö'=>'o','ç'=>'c', "\u{0307}"=>'']);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $name), '-');

        return $slug !== '' ? $slug : 'account-' . $this->id;
    }

    public function sshUsers(): Collection
    {
        return $this->sshUsers;
    }

    public function addSshUser(SshUser $sshUser): void
    {
        if (!$this->sshUsers->contains($sshUser)) {
            $this->sshUsers->add($sshUser);
        }
        $sshUser->setAccount($this);
    }

    public function removeSshUser(SshUser $sshUser): void
    {
        if ($this->sshUsers->removeElement($sshUser) && $sshUser->account() === $this) {
            $sshUser->setAccount(null);
        }
    }

    public function status(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function active(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function diskQuotaBytes(): ?int
    {
        return $this->diskQuotaBytes;
    }

    public function setDiskQuotaBytes(?int $diskQuotaBytes): void
    {
        $this->diskQuotaBytes = $diskQuotaBytes;
    }

    public function bandwidthLimitBytes(): ?int
    {
        return $this->bandwidthLimitBytes;
    }

    public function setBandwidthLimitBytes(?int $bandwidthLimitBytes): void
    {
        $this->bandwidthLimitBytes = $bandwidthLimitBytes;
    }

    public function cpuQuotaPercent(): ?int
    {
        return $this->cpuQuotaPercent;
    }

    public function setCpuQuotaPercent(?int $cpuQuotaPercent): void
    {
        $this->cpuQuotaPercent = $cpuQuotaPercent;
    }

    public function ramQuotaBytes(): ?int
    {
        return $this->ramQuotaBytes;
    }

    public function setRamQuotaBytes(?int $ramQuotaBytes): void
    {
        $this->ramQuotaBytes = $ramQuotaBytes;
    }

    public function maxProcesses(): ?int
    {
        return $this->maxProcesses;
    }

    public function setMaxProcesses(?int $maxProcesses): void
    {
        $this->maxProcesses = $maxProcesses;
    }

    public function maxDomains(): ?int
    {
        return $this->maxDomains;
    }

    public function setMaxDomains(?int $maxDomains): void
    {
        $this->maxDomains = $maxDomains;
    }

    public function maxMailboxes(): ?int
    {
        return $this->maxMailboxes;
    }

    public function setMaxMailboxes(?int $maxMailboxes): void
    {
        $this->maxMailboxes = $maxMailboxes;
    }

    public function maxDatabases(): ?int
    {
        return $this->maxDatabases;
    }

    public function setMaxDatabases(?int $maxDatabases): void
    {
        $this->maxDatabases = $maxDatabases;
    }

    public function maxContainers(): ?int
    {
        return $this->maxContainers;
    }

    public function setMaxContainers(?int $maxContainers): void
    {
        $this->maxContainers = $maxContainers;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $this->notes = $notes;
    }

    public function domains(): Collection
    {
        return $this->domains;
    }

    public function addDomain(Domain $domain): void
    {
        if (!$this->domains->contains($domain)) {
            $this->domains->add($domain);
        }
        $domain->setAccount($this);
    }

    public function remove(Domain $domain): void
    {
        if ($this->domains->removeElement($domain) && $domain->account() === $this) {
            $domain->setAccount(null);
        }
    }

    public function accountUsers(): Collection
    {
        return $this->accountUsers;
    }

    public function owner(): ?AccountUser
    {
        foreach ($this->accountUsers as $member) {
            if (AccountUser::ROLE_OWNER === $member->role()) {
                return $member;
            }
        }

        return null;
    }

    public function addAccountUser(AccountUser $accountUser): void
    {
        if (!$this->accountUsers->contains($accountUser)) {
            $this->accountUsers->add($accountUser);
        }
        $accountUser->setAccount($this);
    }

    public function removeAccountUser(AccountUser $accountUser): void
    {
        if ($this->accountUsers->removeElement($accountUser) && $accountUser->account() === $this) {
            $accountUser->setAccount(null);
        }
    }
}
