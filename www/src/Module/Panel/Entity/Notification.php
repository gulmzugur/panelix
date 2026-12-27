<?php

declare(strict_types=1);

namespace App\Module\Panel\Entity;

use App\Shared\Database\HasPublicUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'notification')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Entity]
class Notification
{
    use HasPublicUuid;

    public const TYPE_INFO = 'info';
    public const TYPE_WARNING = 'warning';
    public const TYPE_ERROR = 'error';
    public const TYPE_SUCCESS = 'success';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 255, nullable: false)]
    private ?string $title = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $message = null;

    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    private string $type = self::TYPE_INFO;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTime $createdAt = null;

    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $source = null;

    public function setSource(?string $source): void
    {
        $this->source = $source;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function title(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): void
    {
        $this->message = $message;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function created(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    #[ORM\PrePersist]
    public function prePersist(): void
    {
        $this->createdAt = new \DateTime();
    }
}
