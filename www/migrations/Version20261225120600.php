<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120600 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Veritabanları, Redis profilleri ve yedekleme';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('database_server');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('is_active', 'boolean');
        $table->addColumn('is_default', 'boolean');
        $table->addColumn('engine', 'string', ['length' => 64]);
        $table->addColumn('version', 'string', ['length' => 64]);
        $table->addColumn('host', 'string', ['length' => 255]);
        $table->addColumn('port', 'integer');
        $table->addColumn('user_name', 'string', ['length' => 255]);
        $table->addColumn('password', 'text');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['host', 'user_name'], 'host_user_name_idx');

        $table = $schema->createTable('database');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('database_server_id', 'integer', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('name', 'string', ['length' => 255]);
        $table->addColumn('type', 'string', ['length' => 16]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['name'], 'UNIQ_C953062E5E237E06');
        $table->addIndex(['domain_id'], 'IDX_C953062E115F0EE5');
        $table->addIndex(['database_server_id'], 'IDX_C953062EF57A233E');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_C953062E115F0EE5');
        $table->addForeignKeyConstraint('database_server', ['database_server_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_C953062EF57A233E');

        $table = $schema->createTable('database_user');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('database_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('user_name', 'string', ['length' => 255]);
        $table->addColumn('password', 'text');
        $table->addColumn('permissions', 'string', ['length' => 64]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['user_name'], 'UNIQ_FFEE940524A232CF');
        $table->addIndex(['database_id'], 'IDX_FFEE9405F0AA09DB');
        $table->addForeignKeyConstraint('database', ['database_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_FFEE9405F0AA09DB');

        $table = $schema->createTable('redis_profile');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('name', 'string', ['length' => 80]);
        $table->addColumn('username', 'string', ['length' => 80]);
        $table->addColumn('database_index', 'integer');
        $table->addColumn('credential', 'text', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['domain_id', 'name'], 'redis_profile_name');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE']);

        $table = $schema->createTable('backup_target');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('fingerprint', 'string', ['length' => 64]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('name', 'string', ['length' => 80]);
        $table->addColumn('settings', 'json');
        $table->addColumn('checked', 'integer', ['notnull' => false]);
        $table->addColumn('reachable', 'boolean', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['fingerprint']);

        $table = $schema->createTable('backup_plan');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('account_id', 'integer', ['notnull' => false]);
        $table->addColumn('domain_id', 'integer', ['notnull' => false]);
        $table->addColumn('target_id', 'integer', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('name', 'string', ['length' => 64]);
        $table->addColumn('enabled', 'boolean');
        $table->addColumn('minute', 'string', ['length' => 32]);
        $table->addColumn('hour', 'string', ['length' => 32]);
        $table->addColumn('day_of_month', 'string', ['length' => 32]);
        $table->addColumn('month', 'string', ['length' => 32]);
        $table->addColumn('day_of_week', 'string', ['length' => 32]);
        $table->addColumn('keep_local', 'integer');
        $table->addColumn('keep_remote', 'integer');
        $table->addColumn('scope', 'string', ['length' => 16]);
        $table->addColumn('last_run_at', 'datetime', ['notnull' => false]);
        $table->addColumn('notify_email', 'string', ['length' => 255, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['name'], 'UNIQ_465ADEE15E237E06');
        $table->addIndex(['account_id'], 'IDX_465ADEE19B6B5FBA');
        $table->addIndex(['domain_id'], 'IDX_465ADEE1115F0EE5');
        $table->addIndex(['target_id'], 'IDX_465ADEE1158E0B66');
        $table->addForeignKeyConstraint('backup_target', ['target_id'], ['id'], ['onDelete' => 'RESTRICT'], 'FK_465ADEE1158E0B66');
        $table->addForeignKeyConstraint('account', ['account_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_465ADEE19B6B5FBA');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_465ADEE1115F0EE5');

        $table = $schema->createTable('backup_plan_run');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('plan_id', 'integer');
        $table->addColumn('started_at', 'datetime');
        $table->addColumn('finished_at', 'datetime', ['notnull' => false]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('message', 'text', ['notnull' => false]);
        $table->addColumn('files', 'json', ['notnull' => false]);
        $table->addColumn('duration', 'bigint');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['plan_id'], 'IDX_2B22D226E899029B');
        $table->addIndex(['plan_id', 'started_at'], 'IDX_BACKUP_RUN_PLAN_TIME');
        $table->addIndex(['started_at'], 'ix_backup_plan_run_started_at');
        $table->addForeignKeyConstraint('backup_plan', ['plan_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_2B22D226E899029B');
    }
}
