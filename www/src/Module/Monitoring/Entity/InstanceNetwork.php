<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Ağ trafiği örnekleri — Panelix'e özgü (bant genişliği takibi).
 */
#[ORM\Table(name: 'instance_network')]
#[ORM\Index(name: 'ix_instance_network_created_at', columns: ['created_at'])]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class InstanceNetwork
{
    use Sample;

    #[ORM\Column(type: 'bigint', nullable: false)]
    private ?int $rxBytes = null;

    #[ORM\Column(type: 'bigint', nullable: false)]
    private ?int $txBytes = null;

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