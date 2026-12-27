<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Entity;

use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;
use App\Module\Site\Entity\Domain;

/**
 * Site bazlı bant genişliği ölçümü (nginx access log + iptables/vnstat bazlı).
 */
#[ORM\Table(name: 'domain_bandwidth')]
#[ORM\UniqueConstraint(name: 'UNIQ_DOMAIN_BANDWIDTH_DOMAIN_DAY', columns: ['domain_id', 'day'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class DomainBandwidth
{
    use HasPublicUuid;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: 'App\Module\Site\Entity\Domain', inversedBy: 'bandwidthRecords')]
    #[ORM\JoinColumn(name: 'domain_id', referencedColumnName: 'id', onDelete: 'CASCADE', nullable: false)]
    private ?Domain $domain = null;

    #[ORM\Column(type: 'date', nullable: false)]
    private ?\DateTimeInterface $day = null;

    #[ORM\Column(type: 'bigint', nullable: false)]
    private int $rxBytes = 0;

    #[ORM\Column(type: 'bigint', nullable: false)]
    private int $txBytes = 0;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?int $inode = null;

    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    private int $logOffset = 0;

    public function inode(): ?int
    {
        return $this->inode;
    }

    public function offset(): int
    {
        return $this->logOffset;
    }

    public function checkpoint(int $inode, int $offset): void
    {
        $this->inode = $inode;
        $this->logOffset = $offset;
    }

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

    public function day(): ?\DateTimeInterface
    {
        return $this->day;
    }

    public function setDay(\DateTimeInterface $day): void
    {
        $this->day = $day;
    }

    public function rx(): ?int
    {
        return $this->rxBytes;
    }

    public function setRxBytes(int $rxBytes): void
    {
        $this->rxBytes = $rxBytes;
    }

    public function tx(): ?int
    {
        return $this->txBytes;
    }

    public function setTxBytes(int $txBytes): void
    {
        $this->txBytes = $txBytes;
    }
}