<?php

declare(strict_types=1);

namespace App\Module\Site\Entity;

use App\Module\Account\Entity\Account;
use App\Module\Cloudflare\Entity\CloudflareZone;
use App\Module\CronJob\Entity\CronJob;
use App\Module\Database\Entity\Database;
use App\Module\Deploy\Entity\DeploySettings;
use App\Module\Deploy\Entity\Deployment;
use App\Module\Ftp\Entity\FtpUser;
use App\Module\Monitoring\Entity\DomainBandwidth;
use App\Module\Ssl\Entity\Certificate;
use App\Module\Supervisor\Entity\SupervisorProcess;
use App\Module\WebServer\Entity\BasicAuth;
use App\Module\WebServer\Entity\BlockedBot;
use App\Module\WebServer\Entity\BlockedIp;
use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Panelix Domain entity.
 */
#[ORM\Table(name: 'domain')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Domain
{
    use HasPublicUuid;
    use Timestamps;

    public const TYPE_PHP = 'php';
    public const TYPE_NODEJS = 'nodejs';
    public const TYPE_GO = 'go';
    public const TYPE_STATIC = 'static';
    public const TYPE_PYTHON = 'python';
    public const TYPE_REVERSE_PROXY = 'reverse-proxy';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $type = null;

    #[ORM\Column(type: 'integer', nullable: true, unique: true)]
    private ?int $goPort = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $runtimeOptions = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 128, unique: true, nullable: false)]
    private ?string $domainName = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $rootDirectory = null;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[a-z][-a-z0-9_]+$/iu')]
    #[Assert\Length(min: 3, max: 32)]
    #[ORM\Column(type: 'string', length: 64, unique: true, nullable: false)]
    private ?string $user = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $userPassword = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $sshKeys = null;

    #[ORM\Column(type: 'boolean')]
    private bool $httpToHttps = true;

    #[ORM\Column(type: 'boolean')]
    private bool $wwwRedirect = false;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $htaccessRules = null;

    #[ORM\Column(type: 'boolean')]
    private bool $htaccessEnabled = false;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $additionalNginxSettings = null;

    #[ORM\Column(type: 'boolean')]
    private bool $pageSpeedEnabled = false;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $pageSpeedSettings = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $vhostTemplate = null;

    #[ORM\Column(type: 'boolean')]
    private bool $siteIsolationEnabled = false;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $reverseProxyUrl = null;

    #[ORM\Column(type: 'boolean')]
    private bool $varnishCache = false;

    #[ORM\Column(type: 'boolean')]
    private bool $allowTrafficFromCloudflareOnly = false;

    // --- WAF + web ekstra ayarları ---
    // Eski kayıtlardaki NULL değerleri okurken varsayılan ayarları kullan.

    /**
     * ModSecurity (kuruluysa) — domain başına açma/kapama.
     */
    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $wafEnabled = false;

    /**
     * Yönetilen nginx-düzeyi WAF kuralları (istek deseni engelleme).
     */
    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $wafRulesEnabled = false;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $rateLimitEnabled = false;

    /**
     * Dakikada istek limiti (limit_req_zone rate).
     */
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $rateLimitRequests = 300;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $rateLimitBurst = 60;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $errorPagesEnabled = false;

    /**
     * {code: path} map — örn. {"404": "/errors/404.html"} (docroot-relative).
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $errorPages = [];

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $customHeadersEnabled = false;

    /**
     * [{name, value}] — her yanıtına add_header ... always.
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $customHeaders = [];

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $gzipEnabled = false;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $brotliEnabled = false;

    #[ORM\ManyToOne(targetEntity: Account::class, inversedBy: 'domains')]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Account $account = null;

    #[ORM\OneToOne(targetEntity: BasicAuth::class, inversedBy: 'domain', cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(name: 'basic_auth_id', referencedColumnName: 'id', onDelete: 'SET NULL', nullable: true)]
    private ?BasicAuth $basicAuth = null;

    /** @var Collection<int, BlockedIp> */
    #[ORM\OneToMany(targetEntity: BlockedIp::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    #[ORM\OrderBy(['ip' => 'ASC'])]
    private Collection $blockedIps;

    /** @var Collection<int, BlockedBot> */
    #[ORM\OneToMany(targetEntity: BlockedBot::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    #[ORM\OrderBy(['botName' => 'ASC'])]
    private Collection $blockedBots;

    /** @var Collection<int, Certificate> */
    #[ORM\OneToMany(targetEntity: Certificate::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    private Collection $certificates;

    #[ORM\OneToOne(targetEntity: Certificate::class, inversedBy: 'domainActive')]
    #[ORM\JoinColumn(name: 'active_certificate_id', referencedColumnName: 'id', onDelete: 'SET NULL', nullable: true)]
    private ?Certificate $activeCertificate = null;

    /** @var Collection<int, Database> */
    #[ORM\OneToMany(targetEntity: Database::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    private Collection $databases;

    /** @var Collection<int, CronJob> */
    #[ORM\OneToMany(targetEntity: CronJob::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    private Collection $cronJobs;

    /** @var Collection<int, FtpUser> */
    #[ORM\OneToMany(targetEntity: FtpUser::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    private Collection $ftpUsers;

    /** @var Collection<int, Subdomain> */
    #[ORM\OneToMany(targetEntity: Subdomain::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    #[ORM\OrderBy(['host' => 'ASC'])]
    private Collection $subdomains;

    #[ORM\OneToOne(targetEntity: PhpSettings::class, fetch: 'EAGER', mappedBy: 'domain', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private ?PhpSettings $phpSettings = null;

    #[ORM\OneToOne(targetEntity: NodejsSettings::class, fetch: 'EAGER', mappedBy: 'domain', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private ?NodejsSettings $nodejsSettings = null;

    #[ORM\OneToOne(targetEntity: PythonSettings::class, fetch: 'EAGER', mappedBy: 'domain', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private ?PythonSettings $pythonSettings = null;

    #[ORM\OneToOne(targetEntity: DeploySettings::class, mappedBy: 'domain', cascade: ['persist', 'remove'])]
    private ?DeploySettings $deploySettings = null;

    /** @var Collection<int, Deployment> */
    #[ORM\OneToMany(targetEntity: Deployment::class, mappedBy: 'domain', cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'DESC', 'id' => 'DESC'])]
    private Collection $deployments;

    /** @var Collection<int, SupervisorProcess> */
    #[ORM\OneToMany(targetEntity: SupervisorProcess::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    private Collection $supervisorProcesses;

    #[ORM\OneToOne(targetEntity: CloudflareZone::class, mappedBy: 'domain', cascade: ['persist', 'remove'])]
    private ?CloudflareZone $cloudflareZone = null;

    /** @var Collection<int, DomainBandwidth> */
    #[ORM\OneToMany(targetEntity: DomainBandwidth::class, mappedBy: 'domain', cascade: ['all'], orphanRemoval: true)]
    private Collection $bandwidthRecords;

    #[ORM\Column(name: 'web_suspended', type: 'boolean', options: ['default' => false])]
    private bool $webSuspended = false;

    public function __construct()
    {
        $this->blockedIps = new ArrayCollection();
        $this->blockedBots = new ArrayCollection();
        $this->certificates = new ArrayCollection();
        $this->databases = new ArrayCollection();
        $this->cronJobs = new ArrayCollection();
        $this->ftpUsers = new ArrayCollection();
        $this->subdomains = new ArrayCollection();
        $this->deployments = new ArrayCollection();
        $this->supervisorProcesses = new ArrayCollection();
        $this->bandwidthRecords = new ArrayCollection();
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function runtimeOptions(): array
    {
        return $this->runtimeOptions ?? [];
    }

    public function setRuntimeOptions(array $options): void
    {
        $this->runtimeOptions = $options;
    }

    public function goPort(): ?int
    {
        return $this->goPort;
    }

    public function setGoPort(int $port): void
    {
        if ($port < 20000 || $port > 29999) {
            throw new \InvalidArgumentException('Geçersiz Go uygulama portu.');
        }
        $this->goPort = $port;
    }

    public function type(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function getDomainName(): ?string
    {
        return $this->domainName;
    }

    public function setDomainName(string $domainName): void
    {
        $this->domainName = $domainName;
    }

    public function root(): ?string
    {
        return $this->rootDirectory;
    }

    public function setRootDirectory(string $rootDirectory): void
    {
        $this->rootDirectory = $rootDirectory;
    }

    public function user(): ?string
    {
        return $this->user;
    }

    public function setUser(string $user): void
    {
        $this->user = $user;
    }

    /**
     * Site user ev dizini: /home/<account>/<domain>.
     * Tüm domainler bir hesaba bağlıdır; site kullanıcıları hesap dizini altında yaşar.
     */
    public function userHome(): string
    {
        // Existing Unix homes are authoritative across upgrades and account renames.
        if ($this->user && function_exists('posix_getpwnam')) {
            $home = posix_getpwnam($this->user)['dir'] ?? '';
            if (preg_match('~^/home/[a-z0-9_-]+/([a-z0-9_.-]+)$~D', $home, $match)
                && in_array($match[1], [$this->user, $this->domainName], true)) {
                return $home;
            }
        }
        $accountDirectory = $this->account !== null ? $this->account->directory() : '';

        return '/home/' . ($accountDirectory !== '' ? $accountDirectory . '/' : '') . ($this->domainName ?: $this->user);
    }

    public function keys(): ?string
    {
        return $this->sshKeys;
    }

    public function setSshKeys(?string $sshKeys): void
    {
        $this->sshKeys = $sshKeys;
    }

    public function httpToHttps(): bool
    {
        return $this->httpToHttps;
    }

    public function setHttpToHttps(bool $flag): void
    {
        $this->httpToHttps = $flag;
    }

    public function wwwRedirect(): bool
    {
        return $this->wwwRedirect;
    }

    public function setWwwRedirect(bool $flag): void
    {
        $this->wwwRedirect = $flag;
    }

    public function htaccessRules(): ?string
    {
        return $this->htaccessRules;
    }

    public function setHtaccessRules(?string $htaccessRules): void
    {
        $this->htaccessRules = $htaccessRules;
    }

    public function htaccessEnabled(): bool
    {
        return $this->htaccessEnabled;
    }

    public function setHtaccessEnabled(bool $flag): void
    {
        $this->htaccessEnabled = $flag;
    }

    public function webSuspended(): bool
    {
        return $this->webSuspended;
    }

    public function setWebSuspended(bool $suspended): void
    {
        $this->webSuspended = $suspended;
    }

    public function additionalNginxSettings(): ?string
    {
        return $this->additionalNginxSettings;
    }

    public function setAdditionalNginxSettings(?string $additionalNginxSettings): void
    {
        $this->additionalNginxSettings = $additionalNginxSettings;
    }

    public function pageSpeedEnabled(): bool
    {
        return $this->pageSpeedEnabled;
    }

    public function setPageSpeedEnabled(bool $flag): void
    {
        $this->pageSpeedEnabled = $flag;
    }

    public function pageSpeedSettings(): ?string
    {
        return $this->pageSpeedSettings;
    }

    public function setPageSpeedSettings(?string $pageSpeedSettings): void
    {
        $this->pageSpeedSettings = $pageSpeedSettings;
    }

    public function template(): ?string
    {
        return $this->vhostTemplate;
    }

    public function setVhostTemplate(string $vhostTemplate): void
    {
        $this->vhostTemplate = $vhostTemplate;
    }

    public function siteIsolationEnabled(): bool
    {
        return $this->siteIsolationEnabled;
    }

    public function setSiteIsolationEnabled(bool $flag): void
    {
        $this->siteIsolationEnabled = $flag;
    }

    public function proxy(): ?string
    {
        return $this->reverseProxyUrl;
    }

    public function setReverseProxyUrl(?string $reverseProxyUrl): void
    {
        $this->reverseProxyUrl = $reverseProxyUrl;
    }

    public function varnishCache(): bool
    {
        return $this->varnishCache;
    }

    public function setVarnishCache(bool $flag): void
    {
        $this->varnishCache = $flag;
    }

    public function allowTrafficFromCloudflareOnly(): bool
    {
        return $this->allowTrafficFromCloudflareOnly;
    }

    public function setAllowTrafficFromCloudflareOnly(bool $flag): void
    {
        $this->allowTrafficFromCloudflareOnly = $flag;
    }

    public function wafEnabled(): bool
    {
        return $this->wafEnabled ?? false;
    }

    public function setWafEnabled(bool $flag): void
    {
        $this->wafEnabled = $flag;
    }

    public function wafRulesEnabled(): bool
    {
        return $this->wafRulesEnabled ?? false;
    }

    public function setWafRulesEnabled(bool $flag): void
    {
        $this->wafRulesEnabled = $flag;
    }

    public function rateLimitEnabled(): bool
    {
        return $this->rateLimitEnabled ?? false;
    }

    public function setRateLimitEnabled(bool $flag): void
    {
        $this->rateLimitEnabled = $flag;
    }

    public function rateLimitRequests(): int
    {
        return $this->rateLimitRequests ?? 300;
    }

    public function setRateLimitRequests(int $requests): void
    {
        $this->rateLimitRequests = max(1, $requests);
    }

    public function rateLimitBurst(): int
    {
        return $this->rateLimitBurst ?? 60;
    }

    public function setRateLimitBurst(int $burst): void
    {
        $this->rateLimitBurst = max(0, $burst);
    }

    public function errorPagesEnabled(): bool
    {
        return $this->errorPagesEnabled ?? false;
    }

    public function setErrorPagesEnabled(bool $flag): void
    {
        $this->errorPagesEnabled = $flag;
    }

    public function errorPages(): array
    {
        return $this->errorPages ?? [];
    }

    public function setErrorPages(array $errorPages): void
    {
        $this->errorPages = $errorPages;
    }

    public function customHeadersEnabled(): bool
    {
        return $this->customHeadersEnabled ?? false;
    }

    public function setCustomHeadersEnabled(bool $flag): void
    {
        $this->customHeadersEnabled = $flag;
    }

    public function customHeaders(): array
    {
        return $this->customHeaders ?? [];
    }

    public function setCustomHeaders(array $customHeaders): void
    {
        $this->customHeaders = $customHeaders;
    }

    public function gzipEnabled(): bool
    {
        return $this->gzipEnabled ?? false;
    }

    public function setGzipEnabled(bool $flag): void
    {
        $this->gzipEnabled = $flag;
    }

    public function brotliEnabled(): bool
    {
        return $this->brotliEnabled ?? false;
    }

    public function setBrotliEnabled(bool $flag): void
    {
        $this->brotliEnabled = $flag;
    }

    public function account(): ?Account
    {
        return $this->account;
    }

    public function setAccount(?Account $account): void
    {
        $this->account = $account;
    }

    public function basicAuth(): ?BasicAuth
    {
        return $this->basicAuth;
    }

    public function setBasicAuth(?BasicAuth $basicAuth): void
    {
        if ($this->basicAuth === $basicAuth) {
            return;
        }

        $previous = $this->basicAuth;
        $this->basicAuth = $basicAuth;
        if ($previous?->domain() === $this) {
            $previous->setDomain(null);
        }
        if (null !== $basicAuth && $basicAuth->domain() !== $this) {
            $basicAuth->setDomain($this);
        }
    }

    public function blockedIps(): Collection
    {
        return $this->blockedIps;
    }

    public function addBlockedIp(BlockedIp $blockedIp): void
    {
        $this->blockedIps[] = $blockedIp;
    }

    public function removeBlockedIp(BlockedIp $blockedIp): void
    {
        $this->blockedIps->removeElement($blockedIp);
    }

    public function blockedBots(): Collection
    {
        return $this->blockedBots;
    }

    public function addBlockedBot(BlockedBot $blockedBot): void
    {
        $this->blockedBots[] = $blockedBot;
    }

    public function removeBlockedBot(BlockedBot $blockedBot): void
    {
        $this->blockedBots->removeElement($blockedBot);
    }

    public function certificates(): Collection
    {
        return $this->certificates;
    }

    public function addCertificate(Certificate $certificate): void
    {
        $this->certificates[] = $certificate;
    }

    public function removeCertificate(Certificate $certificate): void
    {
        $this->certificates->removeElement($certificate);
    }

    public function activeCertificate(): ?Certificate
    {
        return $this->activeCertificate;
    }

    public function setActiveCertificate(?Certificate $certificate): void
    {
        $this->activeCertificate = $certificate;
    }

    public function databases(): Collection
    {
        return $this->databases;
    }

    public function addDatabase(Database $database): void
    {
        $this->databases[] = $database;
    }

    public function removeDatabase(Database $database): void
    {
        $this->databases->removeElement($database);
    }

    public function cronJobs(): Collection
    {
        return $this->cronJobs;
    }

    public function addCronJob(CronJob $cronJob): void
    {
        $this->cronJobs[] = $cronJob;
    }

    public function removeCronJob(CronJob $cronJob): void
    {
        $this->cronJobs->removeElement($cronJob);
    }

    public function ftpUsers(): Collection
    {
        return $this->ftpUsers;
    }

    public function addFtpUser(FtpUser $ftpUser): void
    {
        $this->ftpUsers[] = $ftpUser;
    }

    public function removeFtpUser(FtpUser $ftpUser): void
    {
        $this->ftpUsers->removeElement($ftpUser);
    }

    public function subdomains(): Collection
    {
        return $this->subdomains;
    }

    public function addSubdomain(Subdomain $subdomain): void
    {
        $this->subdomains[] = $subdomain;
    }

    public function removeSubdomain(Subdomain $subdomain): void
    {
        $this->subdomains->removeElement($subdomain);
    }

    public function phpSettings(): ?PhpSettings
    {
        return $this->phpSettings;
    }

    public function setPhpSettings(?PhpSettings $phpSettings): void
    {
        if ($this->phpSettings === $phpSettings) {
            return;
        }

        $previous = $this->phpSettings;
        $this->phpSettings = $phpSettings;
        if ($previous?->domain() === $this) {
            $previous->setDomain(null);
        }
        if ($phpSettings !== null && $phpSettings->domain() !== $this) {
            $phpSettings->setDomain($this);
        }
    }

    public function nodejsSettings(): ?NodejsSettings
    {
        return $this->nodejsSettings;
    }

    public function setNodejsSettings(?NodejsSettings $nodejsSettings): void
    {
        if ($this->nodejsSettings === $nodejsSettings) {
            return;
        }

        $previous = $this->nodejsSettings;
        $this->nodejsSettings = $nodejsSettings;
        if ($previous?->domain() === $this) {
            $previous->setDomain(null);
        }
        if ($nodejsSettings !== null && $nodejsSettings->domain() !== $this) {
            $nodejsSettings->setDomain($this);
        }
    }

    public function pythonSettings(): ?PythonSettings
    {
        return $this->pythonSettings;
    }

    public function setPythonSettings(?PythonSettings $pythonSettings): void
    {
        if ($this->pythonSettings === $pythonSettings) {
            return;
        }

        $previous = $this->pythonSettings;
        $this->pythonSettings = $pythonSettings;
        if ($previous?->domain() === $this) {
            $previous->setDomain(null);
        }
        if ($pythonSettings !== null && $pythonSettings->domain() !== $this) {
            $pythonSettings->setDomain($this);
        }
    }

    public function deploySettings(): ?DeploySettings
    {
        return $this->deploySettings;
    }

    public function setDeploySettings(?DeploySettings $deploySettings): void
    {
        $this->deploySettings = $deploySettings;
    }

    public function deployments(): Collection
    {
        return $this->deployments;
    }

    public function addDeployment(Deployment $deployment): void
    {
        $this->deployments[] = $deployment;
    }

    public function removeDeployment(Deployment $deployment): void
    {
        $this->deployments->removeElement($deployment);
    }

    public function supervisorProcesses(): Collection
    {
        return $this->supervisorProcesses;
    }

    public function addSupervisorProcess(SupervisorProcess $process): void
    {
        $this->supervisorProcesses[] = $process;
    }

    public function removeSupervisorProcess(SupervisorProcess $process): void
    {
        $this->supervisorProcesses->removeElement($process);
    }

    public function bandwidthRecords(): Collection
    {
        return $this->bandwidthRecords;
    }

    public function addBandwidthRecord(DomainBandwidth $record): void
    {
        $this->bandwidthRecords[] = $record;
    }

    public function removeBandwidthRecord(DomainBandwidth $record): void
    {
        $this->bandwidthRecords->removeElement($record);
    }

    public function cloudflareZone(): ?CloudflareZone
    {
        return $this->cloudflareZone;
    }

    public function setCloudflareZone(?CloudflareZone $cloudflareZone): void
    {
        $this->cloudflareZone = $cloudflareZone;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function clearPassword(): void
    {
        $this->userPassword = null;
    }
}
