<?php

declare(strict_types=1);

namespace App\Module\Panel\Service;

use App\Module\Account\Entity\Account;
use App\Module\Account\Entity\AccountUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Audit event kuyruğu.
 * Statik addEvent çağrıları kernel.terminate'de toplu yazılır.
 */
final class EventQueue
{
    public const EVENT_USER_LOGIN = 'USER_LOGIN';
    public const EVENT_USER_LOGOUT = 'USER_LOGOUT';

    public const EVENT_ACCOUNT_ADD = 'ACCOUNT_ADD';
    public const EVENT_ACCOUNT_UPDATE = 'ACCOUNT_UPDATE';
    public const EVENT_ACCOUNT_DELETE = 'ACCOUNT_DELETE';
    public const EVENT_ACCOUNT_SUSPEND = 'ACCOUNT_SUSPEND';

    public const EVENT_DOMAIN_ADD = 'DOMAIN_ADD';
    public const EVENT_DOMAIN_UPDATE = 'DOMAIN_UPDATE';
    public const EVENT_DOMAIN_DELETE = 'DOMAIN_DELETE';

    public const EVENT_SUBDOMAIN_ADD = 'SUBDOMAIN_ADD';
    public const EVENT_SUBDOMAIN_DELETE = 'SUBDOMAIN_DELETE';

    public const EVENT_DATABASE_ADD = 'DATABASE_ADD';
    public const EVENT_DATABASE_DELETE = 'DATABASE_DELETE';

    public const EVENT_CRON_JOB_ADD = 'CRON_JOB_ADD';
    public const EVENT_CRON_JOB_UPDATE = 'CRON_JOB_UPDATE';
    public const EVENT_CRON_JOB_DELETE = 'CRON_JOB_DELETE';

    public const EVENT_SUPERVISOR_ADD = 'SUPERVISOR_ADD';
    public const EVENT_SUPERVISOR_UPDATE = 'SUPERVISOR_UPDATE';
    public const EVENT_SUPERVISOR_DELETE = 'SUPERVISOR_DELETE';
    public const EVENT_SUPERVISOR_RESTART = 'SUPERVISOR_RESTART';

    public const EVENT_DEPLOY = 'DEPLOY';
    public const EVENT_DEPLOY_ROLLBACK = 'DEPLOY_ROLLBACK';

    public const EVENT_SSL_CERTIFICATE_RENEWAL = 'SSL_CERTIFICATE_RENEWAL';
    public const EVENT_SSL_CERTIFICATE_INSTALL = 'SSL_CERTIFICATE_INSTALL';
    public const EVENT_SSL_CERTIFICATE_DELETE = 'SSL_CERTIFICATE_DELETE';
    public const EVENT_SSL_CERTIFICATE_ADD = 'SSL_CERTIFICATE_INSTALL';

    public const EVENT_FAIL2BAN_BAN = 'FAIL2BAN_BAN';
    public const EVENT_FAIL2BAN_UNBAN = 'FAIL2BAN_UNBAN';
    public const EVENT_FIREWALL_RULE_ADD = 'FIREWALL_RULE_ADD';
    public const EVENT_FIREWALL_RULE_UPDATE = 'FIREWALL_RULE_UPDATE';
    public const EVENT_FIREWALL_RULE_DELETE = 'FIREWALL_RULE_DELETE';

    public const EVENT_BLOCKED_IP_ADD = 'BLOCKED_IP_ADD';
    public const EVENT_BLOCKED_IP_DELETE = 'BLOCKED_IP_DELETE';
    public const EVENT_BLOCKED_BOT_ADD = 'BLOCKED_BOT_ADD';
    public const EVENT_BLOCKED_BOT_DELETE = 'BLOCKED_BOT_DELETE';

    public const EVENT_SSH_USER_ADD = 'SSH_USER_ADD';
    public const EVENT_SSH_USER_DELETE = 'SSH_USER_DELETE';
    public const EVENT_FTP_USER_ADD = 'FTP_USER_ADD';
    public const EVENT_FTP_USER_DELETE = 'FTP_USER_DELETE';

    public const EVENT_MAIL_DOMAIN_ADD = 'MAIL_DOMAIN_ADD';
    public const EVENT_MAIL_DOMAIN_UPDATE = 'MAIL_DOMAIN_UPDATE';
    public const EVENT_MAIL_DOMAIN_DELETE = 'MAIL_DOMAIN_DELETE';
    public const EVENT_MAIL_ACCOUNT_ADD = 'MAIL_ACCOUNT_ADD';
    public const EVENT_MAIL_ACCOUNT_DELETE = 'MAIL_ACCOUNT_DELETE';
    public const EVENT_MAIL_ACCOUNT_UPDATE = 'MAIL_ACCOUNT_UPDATE';
    public const EVENT_MAIL_ACCOUNT_PASSWORD_UPDATE = 'MAIL_ACCOUNT_PASSWORD_UPDATE';
    public const EVENT_MAIL_ALIAS_ADD = 'MAIL_ALIAS_ADD';
    public const EVENT_MAIL_ALIAS_UPDATE = 'MAIL_ALIAS_UPDATE';
    public const EVENT_MAIL_ALIAS_DELETE = 'MAIL_ALIAS_DELETE';

    public const EVENT_DOCKER_CONTAINER_CREATE = 'DOCKER_CONTAINER_CREATE';
    public const EVENT_DOCKER_CONTAINER_DELETE = 'DOCKER_CONTAINER_DELETE';
    public const EVENT_DOCKER_CONTAINER_ACTION = 'DOCKER_CONTAINER_ACTION';

    public const EVENT_BACKUP_CREATE = 'BACKUP_CREATE';
    public const EVENT_BACKUP_RESTORE = 'BACKUP_RESTORE';
    public const EVENT_BACKUP_DELETE = 'BACKUP_DELETE';

    public const EVENT_CLOUDFLARE_ZONE = 'CLOUDFLARE_ZONE';
    public const EVENT_CLOUDFLARE_CONNECT = 'CLOUDFLARE_CONNECT';
    public const EVENT_CLOUDFLARE_DISCONNECT = 'CLOUDFLARE_DISCONNECT';

    public const EVENT_FILE_MANAGER_CREATE = 'FILE_MANAGER_CREATE';
    public const EVENT_FILE_MANAGER_UPLOAD = 'FILE_MANAGER_UPLOAD';
    public const EVENT_FILE_MANAGER_DELETE = 'FILE_MANAGER_DELETE';
    public const EVENT_FILE_MANAGER_COPY = 'FILE_MANAGER_COPY';
    public const EVENT_FILE_MANAGER_RENAME = 'FILE_MANAGER_RENAME';
    public const EVENT_FILE_MANAGER_SAVE = 'FILE_MANAGER_SAVE';
    public const EVENT_FILE_MANAGER_ARCHIVE = 'FILE_MANAGER_ARCHIVE';
    public const EVENT_FILE_MANAGER_PERMISSIONS = 'FILE_MANAGER_PERMISSIONS';

    public const EVENT_SUBDOMAIN_UPDATE = 'SUBDOMAIN_UPDATE';

    public const EVENT_DATABASE_USER_ADD = 'DATABASE_USER_ADD';
    public const EVENT_DATABASE_USER_UPDATE = 'DATABASE_USER_UPDATE';
    public const EVENT_DATABASE_USER_DELETE = 'DATABASE_USER_DELETE';

    public const EVENT_DOCKER_COMPOSE_CREATE = 'DOCKER_COMPOSE_CREATE';
    public const EVENT_DOCKER_COMPOSE_DELETE = 'DOCKER_COMPOSE_DELETE';
    public const EVENT_DOCKER_COMPOSE_ACTION = 'DOCKER_COMPOSE_ACTION';
    public const EVENT_DOCKER_IMAGE_ACTION = 'DOCKER_IMAGE_ACTION';

    public const EVENT_PHP_SETTINGS_UPDATE = 'PHP_SETTINGS_UPDATE';

    public const EVENT_ACCOUNT_LIMITS_UPDATE = 'ACCOUNT_LIMITS_UPDATE';
    public const EVENT_ACCOUNT_QUOTA_EXCEEDED = 'ACCOUNT_QUOTA_EXCEEDED';

    public const EVENT_SERVICE_START = 'SERVICE_START';
    public const EVENT_SERVICE_STOP = 'SERVICE_STOP';
    public const EVENT_SERVICE_RESTART = 'SERVICE_RESTART';
    public const EVENT_SERVICE_RELOAD = 'SERVICE_RELOAD';

    public const EVENT_SPEED_TEST = 'SPEED_TEST';

    public const EVENT_MFA_ENABLE = 'MFA_ENABLE';
    public const EVENT_MFA_DISABLE = 'MFA_DISABLE';

    public const EVENT_GIT_ACCOUNT_CONNECT = 'GIT_ACCOUNT_CONNECT';
    public const EVENT_GIT_ACCOUNT_DISCONNECT = 'GIT_ACCOUNT_DISCONNECT';

    public const EVENT_OPERATION_LAUNCHED = 'OPERATION_LAUNCHED';
    public const EVENT_OPERATION_SUCCEEDED = 'OPERATION_SUCCEEDED';
    public const EVENT_OPERATION_FAILED = 'OPERATION_FAILED';
    public const EVENT_OPERATION_CANCELLED = 'OPERATION_CANCELLED';
    public const EVENT_OPERATION_RETRIED = 'OPERATION_RETRIED';

    /**
     * Audit meta anahtarları (addEvent $meta parametresi):
     * 'actor'  → User|AccountUser|'system'  (aktör tipi + id)
     * 'target' → ['type' => string, 'id' => int, 'label' => string]
     * 'before' / 'after' → önceki/sonraki durum özeti (dizi)
     * 'correlation' → correlation id (Operation ile eşleşir)
     * 'result' → succeeded / failed / denied / unchanged
     */
    private static array $queuedEvents = [];

    public static function account(string $event, Account $account, ?UserInterface $actor, array $payload = []): void
    {
        self::addEvent($event, $actor, ['uuid' => $account->uuid(), 'name' => $account->name()] + $payload, meta: [
            'target' => ['type' => 'account', 'id' => $account->id(), 'label' => $account->name()],
        ]);
    }

    /** Her olayın kullanıcı ve adres bilgisi kuyruğa alındığı anda sabitlenir. */
    public static function addEvent(string $event, $user = null, array $payload = [], ?Request $request = null, array $meta = []): void
    {
        $actor = $meta['actor'] ?? $user;

        self::$queuedEvents[] = [
            'event' => $event,
            'user' => $user instanceof UserInterface ? $user->getUserIdentifier() : null,
            'address' => $request?->getClientIp(),
            'payload' => $payload,
            'actor' => self::actor($actor),
            'target' => $meta['target'] ?? null,
            'before' => $meta['before'] ?? null,
            'after' => $meta['after'] ?? null,
            'correlation' => $meta['correlation'] ?? null,
            'result' => $meta['result'] ?? null,
        ];
    }

    /**
     * Aktörü (User|AccountUser|'system') yazılabilir tip+id çiftine çözer.
     */
    private static function actor($actor): ?array
    {
        if ($actor === null) {
            return null;
        }

        if ($actor === 'system') {
            return ['type' => 'system', 'id' => null];
        }

        if ($actor instanceof AccountUser) {
            return ['type' => 'account_user', 'id' => $actor->id()];
        }

        if (is_object($actor) && method_exists($actor, 'id')) {
            return ['type' => 'user', 'id' => $actor->id()];
        }

        return null;
    }

    public static function queuedEvents(): array
    {
        return self::$queuedEvents;
    }

    public static function clear(): void
    {
        self::$queuedEvents = [];
    }
}
