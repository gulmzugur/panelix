<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120200 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'İşlem kuyruğu, denetim kayıtları ve bildirimler';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('operation');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('operation_key', 'string', ['length' => 64]);
        $table->addColumn('type', 'string', ['length' => 64]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('stage', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('progress', 'integer', ['notnull' => false]);
        $table->addColumn('actor_type', 'string', ['length' => 16]);
        $table->addColumn('actor_id', 'integer', ['notnull' => false]);
        $table->addColumn('account_id', 'integer', ['notnull' => false]);
        $table->addColumn('resource_type', 'string', ['length' => 32, 'notnull' => false]);
        $table->addColumn('resource_id', 'integer', ['notnull' => false]);
        $table->addColumn('payload', 'json', ['notnull' => false]);
        $table->addColumn('output', 'text', ['notnull' => false]);
        $table->addColumn('error_code', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('retries', 'integer');
        $table->addColumn('max_retries', 'integer');
        $table->addColumn('cancellable', 'boolean');
        $table->addColumn('lease_owner', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('lease_expires_at', 'datetime', ['notnull' => false]);
        $table->addColumn('correlation_id', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('started_at', 'datetime', ['notnull' => false]);
        $table->addColumn('finished_at', 'datetime', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['operation_key'], 'UNIQ_OPERATION_KEY');
        $table->addIndex(['status', 'lease_expires_at'], 'IDX_OPERATION_STATUS');
        $table->addIndex(['status', 'created_at', 'id'], 'IDX_OPERATION_QUEUE');
        $table->addIndex(['created_at', 'id'], 'IDX_OPERATION_HISTORY');
        $table->addIndex(['resource_type', 'resource_id'], 'IDX_OPERATION_RESOURCE');
        $table->addIndex(['account_id'], 'IDX_OPERATION_ACCOUNT');

        $table = $schema->createTable('operation_attempt');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('operation_id', 'integer');
        $table->addColumn('attempt_no', 'integer');
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('error_code', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('duration_ms', 'integer', ['notnull' => false]);
        $table->addColumn('started_at', 'datetime');
        $table->addColumn('finished_at', 'datetime', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['operation_id', 'attempt_no'], 'UNIQ_OP_ATTEMPT_OPERATION');
        $table->addForeignKeyConstraint('operation', ['operation_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_OP_ATTEMPT_OPERATION');

        $table = $schema->createTable('event');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('event', 'string', ['length' => 64]);
        $table->addColumn('user_name', 'string', ['length' => 190, 'notnull' => false]);
        $table->addColumn('remote_address', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('payload', 'json', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('actor_type', 'string', ['length' => 16, 'notnull' => false]);
        $table->addColumn('actor_id', 'integer', ['notnull' => false]);
        $table->addColumn('target_type', 'string', ['length' => 32, 'notnull' => false]);
        $table->addColumn('target_id', 'integer', ['notnull' => false]);
        $table->addColumn('target_label', 'string', ['length' => 190, 'notnull' => false]);
        $table->addColumn('before_state', 'json', ['notnull' => false]);
        $table->addColumn('after_state', 'json', ['notnull' => false]);
        $table->addColumn('correlation_id', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('result', 'string', ['length' => 16, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['created_at'], 'ix_event_created_at');
        $table->addIndex(['event'], 'IX_EVENT_EVENT');
        $table->addIndex(['correlation_id'], 'IX_EVENT_CORRELATION');
        $table->addIndex(['target_type', 'target_id'], 'IX_EVENT_TARGET');

        $table = $schema->createTable('notification');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('title', 'string', ['length' => 255]);
        $table->addColumn('message', 'text', ['notnull' => false]);
        $table->addColumn('type', 'string', ['length' => 16]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('source', 'string', ['length' => 64, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['source']);

        $table = $schema->createTable('notification_read');
        $table->addColumn('notification_id', 'integer');
        $table->addColumn('user_id', 'integer');
        $table->setPrimaryKey(['notification_id', 'user_id']);
        $table->addIndex(['user_id'], 'IDX_NOTIFICATION_READ_USER');
        $table->addForeignKeyConstraint('notification', ['notification_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_READ_NOTIFICATION');
        $table->addForeignKeyConstraint('user', ['user_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_READ_USER');
    }
}
