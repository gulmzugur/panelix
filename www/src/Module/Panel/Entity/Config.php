<?php

declare(strict_types=1);

namespace App\Module\Panel\Entity;

use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'config')]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Config
{
    use HasPublicUuid;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 128, unique: true, nullable: false)]
    private ?string $configKey = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $configValue = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function configKey(): ?string
    {
        return $this->configKey;
    }

    public function setConfigKey(string $configKey): void
    {
        $this->configKey = $configKey;
    }

    public function configValue(): ?string
    {
        return $this->configValue;
    }

    public function setConfigValue(?string $configValue): void
    {
        $this->configValue = $configValue;
    }
}