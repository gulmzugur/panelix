<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'instance_memory')]
#[ORM\Index(name: 'ix_instance_memory_created_at', columns: ['created_at'])]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class InstanceMemory
{
    use Sample;

    #[ORM\Column(type: 'bigint')]
    private ?int $used = null;

    #[ORM\Column(type: 'bigint')]
    private ?int $available = null;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?int $swapUsed = null;

    public function used(): ?int
    {
        return $this->used;
    }

    public function setUsed(int $used): void
    {
        $this->used = $used;
    }

    public function available(): ?int
    {
        return $this->available;
    }

    public function setAvailable(int $available): void
    {
        $this->available = $available;
    }

    public function swapUsed(): ?int
    {
        return $this->swapUsed;
    }

    public function setSwapUsed(?int $swapUsed): void
    {
        $this->swapUsed = $swapUsed;
    }
}