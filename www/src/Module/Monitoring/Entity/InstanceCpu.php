<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'instance_cpu')]
#[ORM\Index(name: 'ix_instance_cpu_created_at', columns: ['created_at'])]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class InstanceCpu
{
    use Sample;

    #[ORM\Column(type: 'integer')]
    private ?int $value = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $details = null;

    public function details(): ?array
    {
        return $this->details;
    }

    public function setDetails(array $details): void
    {
        $this->details = $details;
    }

    public function value(): ?int
    {
        return $this->value;
    }

    public function setValue(int $value): void
    {
        $this->value = $value;
    }
}