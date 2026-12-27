<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Entity;

use App\Module\Site\Entity\Domain;
use Doctrine\ORM\Mapping as ORM;

/**
 * Site başına kaynak kullanımı örneği — site Linux kullanıcısının systemd
 * user slice cgroup'undan (user-<uid>.slice) okunur. Cron ile dakikada bir
 * toplanır (DomainResourceCollector).
 */
#[ORM\Table(name: 'domain_resource_usage')]
#[ORM\Index(name: 'IDX_DOMAIN_RESOURCE_USAGE_DOMAIN_TIME', columns: ['domain_id', 'created_at'])]
#[ORM\Index(name: 'ix_domain_resource_usage_created_at', columns: ['created_at'])]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class DomainResourceUsage
{
    use Sample;

    #[ORM\ManyToOne(targetEntity: Domain::class)]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    /**
     * Örnekleme aralığındaki CPU kullanımı (yüzde, 0-100*cores).
     */
    #[ORM\Column(type: 'integer')]
    private int $cpuPercent = 0;

    #[ORM\Column(type: 'bigint')]
    private int $memoryBytes = 0;

    #[ORM\Column(type: 'integer')]
    private int $processCount = 0;

    public function domain(): ?Domain
    {
        return $this->domain;
    }

    public function setDomain(Domain $domain): void
    {
        $this->domain = $domain;
    }

    public function cpuPercent(): int
    {
        return $this->cpuPercent;
    }

    public function setCpuPercent(int $cpuPercent): void
    {
        $this->cpuPercent = $cpuPercent;
    }

    public function memoryBytes(): int
    {
        return $this->memoryBytes;
    }

    public function setMemoryBytes(int $memoryBytes): void
    {
        $this->memoryBytes = $memoryBytes;
    }

    public function processCount(): int
    {
        return $this->processCount;
    }

    public function setProcessCount(int $processCount): void
    {
        $this->processCount = $processCount;
    }
}
