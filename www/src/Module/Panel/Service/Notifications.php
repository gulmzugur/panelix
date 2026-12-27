<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Module\Panel\Entity\User;
use Doctrine\DBAL\Connection;

final class Notifications
{
    private const JOIN = ' FROM notification n LEFT JOIN notification_read r
        ON r.notification_id = n.id AND r.user_id = ?';

    public function __construct(private readonly Connection $db)
    {
    }

    public function records(User $user): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT n.uuid, n.title, n.message, n.created_at AS created, r.user_id IS NOT NULL AS seen'
            .self::JOIN.' ORDER BY n.id DESC',
            [$user->id()],
        );
    }

    public function unread(User $user): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*)'.self::JOIN.' WHERE r.user_id IS NULL',
            [$user->id()],
        );
    }

    public function read(User $user, string $uuid): bool
    {
        $id = $this->db->fetchOne('SELECT id FROM notification WHERE uuid = ?', [strtolower($uuid)]);
        if ($id === false) {
            return false;
        }

        $this->db->executeStatement(
            'INSERT INTO notification_read (notification_id, user_id) VALUES (?, ?)
             ON CONFLICT (notification_id, user_id) DO NOTHING',
            [$id, $user->id()],
        );

        return true;
    }

    public function readAll(User $user): void
    {
        $this->db->executeStatement(
            'INSERT INTO notification_read (notification_id, user_id)
             SELECT n.id, ?'.self::JOIN.' WHERE r.user_id IS NULL
             ON CONFLICT (notification_id, user_id) DO NOTHING',
            [$user->id(), $user->id()],
        );
    }
}
