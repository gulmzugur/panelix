<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120900 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Sağlık kontrolleri ve güvenlik taramaları';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('health_check_definition');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer', ['notnull' => false]);
        $table->addColumn('scope', 'string', ['length' => 16]);
        $table->addColumn('target', 'string', ['length' => 512]);
        $table->addColumn('check_type', 'string', ['length' => 32]);
        $table->addColumn('interval_seconds', 'integer', ['default' => 60]);
        $table->addColumn('timeout_seconds', 'integer', ['default' => 10]);
        $table->addColumn('expected', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('threshold_fails', 'integer', ['default' => 3]);
        $table->addColumn('window_seconds', 'integer', ['default' => 300]);
        $table->addColumn('verify_retries', 'integer', ['default' => 1]);
        $table->addColumn('notify_level', 'string', ['length' => 16, 'default' => 'warning']);
        $table->addColumn('enabled', 'boolean', ['default' => true]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['scope', 'enabled'], 'IDX_HCD_SCOPE');
        $table->addIndex(['domain_id'], 'IDX_HEALTH_CHECK_DEFINITION_DOMAIN');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_HCD_DOMAIN');

        $table = $schema->createTable('health_check_run');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('definition_id', 'integer');
        $table->addColumn('started_at', 'datetime');
        $table->addColumn('finished_at', 'datetime', ['notnull' => false]);
        $table->addColumn('result', 'string', ['length' => 16]);
        $table->addColumn('latency_ms', 'integer', ['notnull' => false]);
        $table->addColumn('error', 'text', ['notnull' => false]);
        $table->addColumn('measurements', 'json', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['definition_id', 'started_at'], 'IDX_HCR_DEFINITION_TIME');
        $table->addForeignKeyConstraint('health_check_definition', ['definition_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_HCR_DEFINITION');

        $table = $schema->createTable('security_scan');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer', ['notnull' => false]);
        $table->addColumn('scan_type', 'string', ['length' => 32]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('started_at', 'datetime');
        $table->addColumn('finished_at', 'datetime', ['notnull' => false]);
        $table->addColumn('summary', 'json', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id', 'started_at'], 'IDX_SECURITY_SCAN_DOMAIN_TIME');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_SCAN_DOMAIN');

        $table = $schema->createTable('security_scan_finding');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('scan_id', 'integer');
        $table->addColumn('severity', 'string', ['length' => 16]);
        $table->addColumn('kind', 'string', ['length' => 64]);
        $table->addColumn('target', 'string', ['length' => 1024, 'notnull' => false]);
        $table->addColumn('detail', 'text', ['notnull' => false]);
        $table->addColumn('suggested_action_key', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('resolved_at', 'datetime', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['scan_id', 'severity'], 'IDX_FINDING_SCAN');
        $table->addForeignKeyConstraint('security_scan', ['scan_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_FINDING_SCAN');
    }
}
