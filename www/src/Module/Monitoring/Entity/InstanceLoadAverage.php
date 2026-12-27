<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'instance_load_average')]
#[ORM\Index(name: 'ix_instance_load_average_created_at', columns: ['created_at'])]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class InstanceLoadAverage
{
    use Sample;

    #[ORM\Column(type: 'float')]
    private ?float $load1 = null;

    #[ORM\Column(type: 'float')]
    private ?float $load5 = null;

    #[ORM\Column(type: 'float')]
    private ?float $load15 = null;

    public function load1(): ?float
    {
        return $this->load1;
    }

    public function setLoad1(float $load1): void
    {
        $this->load1 = $load1;
    }

    public function load5(): ?float
    {
        return $this->load5;
    }

    public function setLoad5(float $load5): void
    {
        $this->load5 = $load5;
    }

    public function load15(): ?float
    {
        return $this->load15;
    }

    public function setLoad15(float $load15): void
    {
        $this->load15 = $load15;
    }
}