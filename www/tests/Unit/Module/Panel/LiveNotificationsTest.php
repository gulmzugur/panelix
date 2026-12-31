<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\Panel;

use App\Module\Panel\Service\Notifications;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class LiveNotificationsTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE notification (id INTEGER PRIMARY KEY, uuid TEXT, title TEXT, message TEXT, type TEXT, created_at TEXT, source TEXT UNIQUE)');
        $this->db->executeStatement('CREATE TABLE config (config_key TEXT, config_value TEXT)');
    }

    public function testNotificationLinksAreInternalAndRoleAware(): void
    {
        $legacy = ['title' => 'Panelix 1.1.0', 'source' => null];
        foreach ([$legacy, ['source' => 'event:update:123']] as $record) {
            self::assertSame('panelix_admin_update_log', Notifications::destination($record, true));
            self::assertNull(Notifications::destination($record, false));
        }
        self::assertNull(Notifications::destination(['source' => 'event:https://example.org'], true));
        foreach (['DATABASE_ADD', 'DATABASE_DELETE'] as $event) {
            Notifications::publish($this->db, $event, []);
            self::assertSame('panelix_databases', Notifications::destination((new Notifications($this->db))->latest(), false));
        }
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM notification'));
    }

    public function testCriticalAlertsOnlyOnTransitions(): void
    {
        foreach ([false, true, true, false, false, true] as $down) {
            Notifications::incident($this->db, 'service_down', 'nginx', $down, 'Service', 'nginx');
        }
        self::assertSame(['error', 'success', 'error'], $this->db->fetchFirstColumn('SELECT type FROM notification ORDER BY id'));
    }

    public function testPreviewAndNewPreferences(): void
    {
        $this->db->executeStatement("INSERT INTO config VALUES ('notify_event_access', '0')");
        Notifications::publish($this->db, 'MFA_DISABLE', []);
        Notifications::publish($this->db, 'DATABASE_DELETE', ['password' => 'private'], 'denied');
        $inbox = new Notifications($this->db);
        self::assertSame('error', $inbox->latest()['type']);
        self::assertStringNotContainsString('private', $inbox->latest()['message']);
        $inbox->sendTest();
        self::assertSame('info', $inbox->latest()['type']);
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM notification'));
    }

    public function testUpdateEntriesAreNewestFirstAndRedacted(): void
    {
        $rows = \App\Module\Panel\Service\UpdateLog::entries(
            "[2026-12-31T03:00:00+00:00] 1.1.0 downloading\nError token=secret-value\n[2026-12-31T03:00:22+00:00] 1.1.0 verified\n"
        );
        self::assertSame(['success', 'error', 'info'], array_column($rows, 'level'));
        self::assertSame('1.1.0', $rows[0]['version']);
        self::assertStringNotContainsString('secret-value', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    public function testAuditAllowlistAndPreferences(): void
    {
        $this->db->executeStatement("INSERT INTO config VALUES ('notify_event_deploy', '0')");
        Notifications::publish($this->db, 'DEPLOY_RESULT', ['domainName' => 'hidden.test']);
        Notifications::publish($this->db, 'UNKNOWN', []);
        Notifications::publish($this->db, 'FAIL2BAN_BAN', [], 'unchanged');
        Notifications::publish($this->db, 'BACKUP_CREATE', ['plan' => 'nightly', 'status' => 'failed', 'secret' => 'private']);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM notification'));
        $record = (new Notifications($this->db))->latest();
        self::assertSame('error', $record['type']);
        self::assertStringContainsString('nightly', $record['message']);
        self::assertStringNotContainsString('private', $record['message']);
    }
}
