<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Entity;

use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;

trait Sample
{
    use HasPublicUuid;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function created(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): void
    {
        $this->createdAt = $createdAt;
    }
}
