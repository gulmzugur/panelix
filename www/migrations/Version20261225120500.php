<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120500 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Kaynak depoları, dağıtımlar ve zamanlanmış görevler';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('git_account');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('provider', 'string', ['length' => 16]);
        $table->addColumn('account_name', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('token', 'text');
        $table->addColumn('connected', 'boolean');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);

        $table = $schema->createTable('deploy_settings');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('provider', 'string', ['length' => 16]);
        $table->addColumn('repository_url', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('branch', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('webhook_secret', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('auto_deploy_enabled', 'boolean');
        $table->addColumn('build_command', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('release_directory', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('env_vars', 'text', ['notnull' => false]);
        $table->addColumn('keep_releases', 'integer', ['default' => 5]);
        $table->addColumn('use_panel_credentials', 'boolean', ['default' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['domain_id'], 'UNIQ_64BFA289115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_64BFA289115F0EE5');

        $table = $schema->createTable('deployment');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('status', 'string', ['length' => 32]);
        $table->addColumn('commit_hash', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('commit_message', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('release', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('release_tag', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('trigger', 'string', ['length' => 64]);
        $table->addColumn('log', 'text', ['notnull' => false]);
        $table->addColumn('duration', 'integer', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id'], 'IDX_EB1255BE115F0EE5');
        $table->addIndex(['domain_id', 'created_at'], 'IDX_DEPLOYMENT_DOMAIN_TIME');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_EB1255BE115F0EE5');

        $table = $schema->createTable('cron_job');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('minute', 'string', ['length' => 32]);
        $table->addColumn('hour', 'string', ['length' => 32]);
        $table->addColumn('day_of_month', 'string', ['length' => 32]);
        $table->addColumn('month', 'string', ['length' => 32]);
        $table->addColumn('day_of_week', 'string', ['length' => 32]);
        $table->addColumn('command', 'text');
        $table->addColumn('is_active', 'boolean');
        $table->addColumn('last_execution', 'datetime', ['notnull' => false]);
        $table->addColumn('notification_email', 'text', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id'], 'IDX_8E6EB8E115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_8E6EB8E115F0EE5');

        $table = $schema->createTable('cron_job_run');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('cron_job_id', 'integer');
        $table->addColumn('started_at', 'datetime');
        $table->addColumn('finished_at', 'datetime', ['notnull' => false]);
        $table->addColumn('duration_ms', 'integer', ['notnull' => false]);
        $table->addColumn('exit_code', 'integer', ['notnull' => false]);
        $table->addColumn('output', 'text', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['cron_job_id', 'started_at'], 'IDX_CJR_CRON_TIME');
        $table->addForeignKeyConstraint('cron_job', ['cron_job_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_CJR_CRON');

        $table = $schema->createTable('docker_compose_project');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('name', 'string', ['length' => 64]);
        $table->addColumn('compose_file', 'string', ['length' => 255]);
        $table->addColumn('content', 'text');
        $table->addColumn('status', 'string', ['length' => 255, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['name'], 'UNIQ_3F59C99C5E237E06');
        $table->addIndex(['domain_id'], 'IDX_3F59C99C115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_3F59C99C115F0EE5');

        $table = $schema->createTable('docker_container');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('name', 'string', ['length' => 64]);
        $table->addColumn('container_id', 'string', ['length' => 64]);
        $table->addColumn('image', 'string', ['length' => 255]);
        $table->addColumn('ports', 'text', ['notnull' => false]);
        $table->addColumn('env', 'text', ['notnull' => false]);
        $table->addColumn('volumes', 'text', ['notnull' => false]);
        $table->addColumn('restart_policy', 'string', ['length' => 16]);
        $table->addColumn('status', 'string', ['length' => 32, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['container_id']);
        $table->addUniqueIndex(['name'], 'UNIQ_71F0167E5E237E06');
        $table->addIndex(['domain_id'], 'IDX_71F0167E115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_71F0167E115F0EE5');
    }
}
