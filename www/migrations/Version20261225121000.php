<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225121000 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Olaylar, entegrasyonlar ve düzeltme işlemleri';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('integration_connection');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('provider', 'string', ['length' => 32]);
        $table->addColumn('name', 'string', ['length' => 128]);
        $table->addColumn('account_id', 'integer', ['notnull' => false]);
        $table->addColumn('encrypted_credential', 'text');
        $table->addColumn('status', 'string', ['length' => 16, 'default' => 'new']);
        $table->addColumn('last_test_at', 'datetime', ['notnull' => false]);
        $table->addColumn('last_test_result', 'text', ['notnull' => false]);
        $table->addColumn('metadata', 'json', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['provider', 'status'], 'IDX_INTCO_PROVIDER');

        $table = $schema->createTable('incident');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('account_id', 'integer', ['notnull' => false]);
        $table->addColumn('resource_type', 'string', ['length' => 32]);
        $table->addColumn('resource_id', 'integer', ['notnull' => false]);
        $table->addColumn('severity', 'string', ['length' => 16]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('signature', 'string', ['length' => 128]);
        $table->addColumn('correlation_key', 'string', ['length' => 128, 'notnull' => false]);
        $table->addColumn('title', 'string', ['length' => 255]);
        $table->addColumn('first_seen_at', 'datetime');
        $table->addColumn('last_seen_at', 'datetime');
        $table->addColumn('occurrences', 'integer', ['default' => 1]);
        $table->addColumn('acknowledged_by', 'string', ['length' => 190, 'notnull' => false]);
        $table->addColumn('muted_until', 'datetime', ['notnull' => false]);
        $table->addColumn('resolved_at', 'datetime', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['status', 'severity'], 'IDX_INCIDENT_OPEN');
        $table->addIndex(['resource_type', 'resource_id'], 'IDX_INCIDENT_RESOURCE');
        $table->addIndex(['signature', 'last_seen_at'], 'IDX_INCIDENT_SIGNATURE');
        $table->addIndex(['account_id'], 'IDX_INCIDENT_ACCOUNT');

        $table = $schema->createTable('incident_evidence');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('incident_id', 'integer');
        $table->addColumn('kind', 'string', ['length' => 16]);
        $table->addColumn('ref', 'string', ['length' => 512, 'notnull' => false]);
        $table->addColumn('time_from', 'datetime', ['notnull' => false]);
        $table->addColumn('time_to', 'datetime', ['notnull' => false]);
        $table->addColumn('masked_summary', 'text', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['incident_id'], 'IDX_INC_EVIDENCE_INCIDENT');
        $table->addForeignKeyConstraint('incident', ['incident_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_INC_EVIDENCE');

        $table = $schema->createTable('remediation_action');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('action_key', 'string', ['length' => 64]);
        $table->addColumn('version', 'integer', ['default' => 1]);
        $table->addColumn('risk', 'string', ['length' => 8]);
        $table->addColumn('preconditions', 'json', ['notnull' => false]);
        $table->addColumn('params_schema', 'json', ['notnull' => false]);
        $table->addColumn('verify_steps', 'json', ['notnull' => false]);
        $table->addColumn('enabled', 'boolean', ['default' => true]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['action_key', 'version'], 'UNIQ_REM_ACTION');

        $table = $schema->createTable('remediation_policy');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('account_id', 'integer', ['notnull' => false]);
        $table->addColumn('action_key', 'string', ['length' => 64]);
        $table->addColumn('mode', 'string', ['length' => 16]);
        $table->addColumn('max_retries', 'integer', ['default' => 1]);
        $table->addColumn('cooldown_seconds', 'integer', ['default' => 600]);
        $table->addColumn('daily_limit', 'integer', ['default' => 5]);
        $table->addColumn('window_start', 'string', ['length' => 5, 'notnull' => false]);
        $table->addColumn('window_end', 'string', ['length' => 5, 'notnull' => false]);
        $table->addColumn('min_severity', 'string', ['length' => 16, 'default' => 'major']);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['account_id', 'action_key'], 'UNIQ_REM_POLICY');

        $table = $schema->createTable('remediation_run');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('incident_id', 'integer');
        $table->addColumn('action_key', 'string', ['length' => 64]);
        $table->addColumn('policy_id', 'integer', ['notnull' => false]);
        $table->addColumn('operation_id', 'integer', ['notnull' => false]);
        $table->addColumn('actor_type', 'string', ['length' => 16]);
        $table->addColumn('attempt', 'integer', ['default' => 1]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('result', 'json', ['notnull' => false]);
        $table->addColumn('started_at', 'datetime');
        $table->addColumn('finished_at', 'datetime', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['incident_id', 'started_at'], 'IDX_REM_RUN_INCIDENT');
        $table->addForeignKeyConstraint('incident', ['incident_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_REM_RUN_INCIDENT');

        $table = $schema->createTable('webhook_endpoint');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('url', 'string', ['length' => 1024]);
        $table->addColumn('secret_ref', 'string', ['length' => 128, 'notnull' => false]);
        $table->addColumn('events', 'json', ['notnull' => false]);
        $table->addColumn('enabled', 'boolean', ['default' => true]);
        $table->addColumn('created_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);

        $table = $schema->createTable('notification_delivery');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('incident_id', 'integer', ['notnull' => false]);
        $table->addColumn('channel', 'string', ['length' => 16]);
        $table->addColumn('target', 'string', ['length' => 255]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('attempts', 'integer', ['default' => 0]);
        $table->addColumn('last_error', 'text', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('delivered_at', 'datetime', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['incident_id', 'channel'], 'IDX_NOTIF_DELIVERY');
        $table->addForeignKeyConstraint('incident', ['incident_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_NOTIF_INCIDENT');

        $table = $schema->createTable('ai_analysis_run');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('incident_id', 'integer', ['notnull' => false]);
        $table->addColumn('connection_id', 'integer', ['notnull' => false]);
        $table->addColumn('provider', 'string', ['length' => 32]);
        $table->addColumn('model', 'string', ['length' => 64]);
        $table->addColumn('prompt_version', 'string', ['length' => 32]);
        $table->addColumn('input_ref', 'string', ['length' => 512, 'notnull' => false]);
        $table->addColumn('output', 'json', ['notnull' => false]);
        $table->addColumn('suggested_actions', 'json', ['notnull' => false]);
        $table->addColumn('usage_tokens', 'integer', ['notnull' => false]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('created_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['incident_id', 'created_at'], 'IDX_AI_INCIDENT');
        $table->addForeignKeyConstraint('incident', ['incident_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_AI_INCIDENT');
    }
}
