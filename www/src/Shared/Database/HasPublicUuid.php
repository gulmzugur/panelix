<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

trait HasPublicUuid
{
    #[ORM\Column(length: 36, unique: true, options: ['default' => ''])]
    private string $uuid;

    #[ORM\PrePersist]
    public function uuid(): string
    {
        return $this->uuid ??= Uuid::v4()->toRfc4122();
    }
}
