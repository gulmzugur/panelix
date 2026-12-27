<?php

declare(strict_types=1);

namespace App\Module\WebServer\Entity;

use App\Shared\Database\HasPublicUuid;
use App\Shared\Database\Timestamps;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'vhost_template')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class VhostTemplate
{
    use HasPublicUuid;
    use Timestamps;

    public const NAME_GENERIC = 'Generic';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 64, unique: true, nullable: false)]
    private ?string $name = null;

    #[ORM\Column(type: 'string', length: 64, nullable: false)]
    private ?string $type = null;

    #[ORM\Column(type: 'text', nullable: false)]
    private ?string $template = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isCustom = false;

    public function id(): ?int
    {
        return $this->id;
    }

    public function name(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function type(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function template(): ?string
    {
        return $this->template;
    }

    public function setTemplate(string $template): void
    {
        $this->template = $template;
    }

    public function custom(): bool
    {
        return $this->isCustom;
    }

    public function setIsCustom(bool $flag): void
    {
        $this->isCustom = $flag;
    }
}
