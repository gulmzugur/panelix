<?php

declare(strict_types=1);

namespace App\Module\Panel\Entity;

use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'timezone')]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Timezone
{
    use HasPublicUuid;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 64, unique: true, nullable: false)]
    private ?string $timezone = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function timezone(): ?string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): void
    {
        $this->timezone = $timezone;
    }
}