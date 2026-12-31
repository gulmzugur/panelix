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

    /** Never use a stored value as a URL. Older update notifications had no source. */
    public static function destination(array $record, bool $superAdmin): ?string
    {
        $source = $record['source'] ?? '';
        if ($source === '' && preg_match('/^Panelix \d+\.\d+\.\d+$/D', $record['title'])) {
            return $superAdmin ? 'panelix_admin_update_log' : null;
        }
        if (str_starts_with($source, 'monitor:')) {
            return $source === 'monitor:root-disk' ? 'panelix_server' : 'panelix_services';
        }
        if (!str_starts_with($source, 'event:')) {
            return null;
        }

        return match (explode(':', $source, 3)[1]) {
            'update' => $superAdmin ? 'panelix_admin_update_log' : null,
            'test' => $superAdmin ? 'panelix_settings' : null,
            'service', 'service_down' => 'panelix_services',
            'disk_usage' => 'panelix_server',
            'backup' => 'panelix_backups',
            'account' => 'panelix_accounts',
            'site' => 'panelix_domains',
            'database' => 'panelix_databases',
            'mail' => 'panelix_mail',
            'docker' => 'panelix_docker',
            'deploy' => 'panelix_deployments',
            'integrations' => 'panelix_integrations',
            'fail2ban' => 'panelix_fail2ban',
            'operation' => 'panelix_operations',
            'cron' => 'panelix_cron',
            'supervisor' => 'panelix_supervisors',
            default => null,
        };
    }

    // The source column is unique for deduplicating active incidents.
    private static function eventSource(string $key): string
    {
        return 'event:'.$key.':'.bin2hex(random_bytes(8));
    }

    /** Only selected, non-sensitive audit fields belong in the shared admin inbox. */
    public static function publish(Connection $db, string $event, array $payload, ?string $result = null): void
    {
        $mapping = match ($event) {
            'BACKUP_DELETE' => ['backup', 'Yedek silme'],
            'SSL_CERTIFICATE_DELETE' => ['certificate', 'TLS sertifikası silme'],
            'MFA_ENABLE' => ['access', 'İki adımlı doğrulamayı etkinleştirme'],
            'MFA_DISABLE' => ['access', 'İki adımlı doğrulamayı kapatma'],
            'SSH_USER_ADD', 'FTP_USER_ADD' => ['access', 'Erişim hesabı oluşturma'],
            'SSH_USER_DELETE', 'FTP_USER_DELETE' => ['access', 'Erişim hesabı silme'],
            'ACCOUNT_ADD' => ['account', 'Hesap oluşturma'],
            'ACCOUNT_DELETE' => ['account', 'Hesap silme'],
            'ACCOUNT_UPDATE', 'ACCOUNT_LIMITS_UPDATE' => ['account', 'Hesap ayarları'],
            'DOMAIN_ADD', 'SUBDOMAIN_ADD' => ['site', 'Site oluşturma'],
            'DOMAIN_DELETE', 'SUBDOMAIN_DELETE' => ['site', 'Site silme'],
            'DOMAIN_UPDATE', 'PHP_SETTINGS_UPDATE' => ['site', 'Site yapılandırması'],
            'DATABASE_ADD' => ['database', 'Veritabanı oluşturma'],
            'DATABASE_DELETE' => ['database', 'Veritabanı silme'],
            'DATABASE_USER_ADD', 'DATABASE_USER_DELETE', 'DATABASE_USER_UPDATE' => ['database', 'Veritabanı kullanıcıları'],
            'MAIL_ACCOUNT_ADD', 'MAIL_ACCOUNT_DELETE', 'MAIL_ACCOUNT_PASSWORD_UPDATE', 'MAIL_ACCOUNT_UPDATE' => ['mail', 'E-posta hesabı'],
            'MAIL_ALIAS_ADD', 'MAIL_ALIAS_UPDATE', 'MAIL_ALIAS_DELETE' => ['mail', 'E-posta yönlendirmesi'],
            'MAIL_DOMAIN_ADD', 'MAIL_DOMAIN_UPDATE', 'MAIL_DOMAIN_DELETE' => ['mail', 'E-posta alan adı'],
            'CRON_JOB_ADD', 'CRON_JOB_UPDATE', 'CRON_JOB_DELETE' => ['jobs', 'Zamanlanmış görev'],
            'SUPERVISOR_ADD', 'SUPERVISOR_DELETE', 'SUPERVISOR_UPDATE', 'SUPERVISOR_RESTART' => ['jobs', 'Supervisor işlemi'],
            'DOCKER_CONTAINER_CREATE', 'DOCKER_CONTAINER_ACTION', 'DOCKER_CONTAINER_DELETE' => ['docker', 'Docker konteyneri'],
            'DOCKER_COMPOSE_CREATE', 'DOCKER_COMPOSE_ACTION', 'DOCKER_COMPOSE_DELETE' => ['docker', 'Docker Compose'],
            'GIT_ACCOUNT_CONNECT', 'GIT_ACCOUNT_DISCONNECT' => ['integrations', 'Git bağlantısı'],
            'CLOUDFLARE_CONNECT', 'CLOUDFLARE_DISCONNECT', 'CLOUDFLARE_ZONE' => ['integrations', 'Cloudflare ayarları'],
            'FILE_MANAGER_DELETE' => ['files', 'Dosya silme'],
            'FILE_MANAGER_PERMISSIONS' => ['files', 'Dosya izinleri'],
            'OPERATION_CANCELLED' => ['operation', 'İşlem iptali'],
            'BACKUP_CREATE' => ['backup', 'Yedekleme'],
            'BACKUP_RESTORE' => ['backup', 'Yedekten geri yükleme'],
            'DEPLOY_RESULT' => ['deploy', 'Git dağıtımı'],
            'SSL_CERTIFICATE_INSTALL', 'SSL_CERTIFICATE_RENEWAL' => ['certificate', 'TLS sertifikası'],
            'SERVICE_START', 'SERVICE_STOP', 'SERVICE_RESTART', 'SERVICE_RELOAD' => ['service', 'Servis işlemi'],
            'FAIL2BAN_BAN', 'FAIL2BAN_UNBAN' => ['fail2ban', 'Fail2Ban'],
            'OPERATION_FAILED', 'OPERATION_SUCCEEDED' => ['operation', 'Arka plan işlemi'],
            default => null,
        };
        if (!$mapping || $result === 'unchanged') {
            return;
        }
        [$key, $title] = $mapping;
        $destination = $key === 'jobs' ? (str_starts_with($event, 'CRON_') ? 'cron' : 'supervisor') : $key;
        $target = $payload['domainName'] ?? $payload['service'] ?? $payload['plan'] ?? $payload['jail'] ?? ($key === 'operation' ? ($payload['type'] ?? '') : '');
        $failed = in_array($result, ['denied', 'failed', 'error'], true) || ($payload['status'] ?? '') === 'failed' || $event === 'OPERATION_FAILED';
        $message = $failed ? 'İşlem başarısız.' : match ($event) {
            'SERVICE_STOP' => 'Servis durduruldu.',
            'SERVICE_START' => 'Servis başlatıldı.',
            'SERVICE_RESTART' => 'Servis yeniden başlatıldı.',
            'SERVICE_RELOAD' => 'Servis yapılandırması yeniden yüklendi.',
            'FAIL2BAN_BAN' => 'IP engellendi.',
            'FAIL2BAN_UNBAN' => 'IP engeli kaldırıldı.',
            default => 'İşlem tamamlandı.',
        };
        try {
            $db->executeStatement(
                "INSERT INTO notification (title, message, type, created_at, source)
                 SELECT ?, ?, ?, datetime('now'), ?
                 WHERE NOT EXISTS (SELECT 1 FROM config WHERE config_key = ? AND config_value = '0')",
                [$title, ($target && is_string($target) ? mb_substr($target, 0, 128).' · ' : '').$message,
                    $failed ? 'error' : 'success', self::eventSource($destination), 'notify_event_'.$key],
            );
        } catch (\Doctrine\DBAL\Exception) {
            // Notification failure must not change an operation's result.
        }
    }

    /** Keep one open incident per source, including across cron restarts. */
    public static function incident(Connection $db, string $key, string $source, bool $problem, string $title, string $message): void
    {
        try {
            $db->transactional(static function (Connection $db) use ($key, $source, $problem, $title, $message): void {
                $active = 'monitor:'.$source;
                if (!$problem && !$db->executeStatement('UPDATE notification SET source = NULL WHERE source = ?', [$active])) {
                    return;
                }
                $db->executeStatement(
                    "INSERT INTO notification (title, message, type, created_at, source)
                     SELECT ?, ?, ?, datetime('now'), ?
                     WHERE NOT EXISTS (SELECT 1 FROM config WHERE config_key = ? AND config_value = '0')
                     ON CONFLICT(source) DO NOTHING",
                    [$title, $message, $problem ? 'error' : 'success', $problem ? $active : self::eventSource($key), 'notify_event_'.$key],
                );
            });
        } catch (\Doctrine\DBAL\Exception) {
            // Keep the metrics collector running when the inbox is unavailable.
        }
    }

    public function sendTest(): void
    {
        $this->db->executeStatement(
            "INSERT INTO notification (title, message, type, created_at, source) VALUES (?, ?, 'info', datetime('now'), ?)",
            ['Panelix · Test bildirimi', 'Canlı bildirim testi tamamlandı. Sunucuda işlem yapılmadı.', self::eventSource('test')],
        );
    }

    public function records(User $user): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT n.uuid, n.source, n.title, n.message, n.created_at AS created, r.user_id IS NOT NULL AS seen'
            .self::JOIN.' ORDER BY n.id DESC',
            [$user->id()],
        );
    }

    public function latest(): ?array
    {
        return $this->db->fetchAssociative('SELECT uuid, source, title, message, type FROM notification ORDER BY id DESC LIMIT 1') ?: null;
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
