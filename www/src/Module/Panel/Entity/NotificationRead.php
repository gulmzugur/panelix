<?php

declare(strict_types=1);

namespace App\Module\Panel\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'notification_read')]
#[ORM\Index(name: 'IDX_NOTIFICATION_READ_USER', columns: ['user_id'])]
class NotificationRead
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: Notification::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Notification $notification,
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
    ) {
    }
}
