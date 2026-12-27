<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'instance_disk_usage')]
#[ORM\Index(name: 'ix_instance_disk_usage_created_at', columns: ['created_at'])]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class InstanceDiskUsage
{
    use Sample;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $fileSystem = null;

    #[ORM\Column(type: 'bigint', nullable: false)]
    private ?int $usedBytes = null;

    #[ORM\Column(type: 'bigint', nullable: false)]
    private ?int $availableBytes = null;

    public function fileSystem(): ?string
    {
        return $this->fileSystem;
    }

    public function setFileSystem(string $fileSystem): void
    {
        $this->fileSystem = $fileSystem;
    }

    public function usedBytes(): ?int
    {
        return $this->usedBytes;
    }

    public function setUsedBytes(int $usedBytes): void
    {
        $this->usedBytes = $usedBytes;
    }

    public function availableBytes(): ?int
    {
        return $this->availableBytes;
    }

    public function setAvailableBytes(int $availableBytes): void
    {
        $this->availableBytes = $availableBytes;
    }
}