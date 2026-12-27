<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120400 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Çalışma ortamları ve uygulama ayarları';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('runtime_installation');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('runtime', 'string', ['length' => 16]);
        $table->addColumn('version', 'string', ['length' => 32]);
        $table->addColumn('binary_path', 'string', ['length' => 512]);
        $table->addColumn('status', 'string', ['length' => 16, 'default' => 'active']);
        $table->addColumn('eol_at', 'date', ['notnull' => false]);
        $table->addColumn('installed_at', 'datetime');
        $table->addColumn('metadata', 'json', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['runtime', 'version', 'binary_path'], 'UNIQ_RUNTIME_INSTALL');

        $table = $schema->createTable('php_settings');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('php_version', 'string', ['length' => 8]);
        $table->addColumn('pool_port', 'integer');
        $table->addUniqueIndex(['pool_port']);
        $table->addColumn('memory_limit', 'string', ['length' => 16]);
        $table->addColumn('max_execution_time', 'integer');
        $table->addColumn('max_input_time', 'integer');
        $table->addColumn('max_input_vars', 'integer');
        $table->addColumn('post_max_size', 'string', ['length' => 16]);
        $table->addColumn('upload_max_file_size', 'string', ['length' => 16]);
        $table->addColumn('additional_configuration', 'text', ['notnull' => false]);
        $table->addColumn('opcache_enable', 'boolean');
        $table->addColumn('pm_max_children', 'integer');
        $table->addColumn('pm_process_idle_timeout', 'integer');
        $table->addColumn('pm_max_requests', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['domain_id'], 'UNIQ_6E4D4475115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_6E4D4475115F0EE5');

        $table = $schema->createTable('nodejs_settings');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('nodejs_version', 'string', ['length' => 16]);
        $table->addColumn('port', 'integer');
        $table->addUniqueIndex(['port']);
        $table->addColumn('npm_start_command', 'string', ['length' => 255, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['domain_id'], 'UNIQ_5EE5CF52115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_5EE5CF52115F0EE5');

        $table = $schema->createTable('python_settings');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('python_version', 'string', ['length' => 16]);
        $table->addColumn('port', 'integer');
        $table->addUniqueIndex(['port']);
        $table->addColumn('start_command', 'string', ['length' => 255, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['domain_id'], 'UNIQ_E02B3E9C115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_E02B3E9C115F0EE5');

        $table = $schema->createTable('app_installation');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('profile', 'string', ['length' => 32]);
        $table->addColumn('version', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('status', 'string', ['length' => 16, 'default' => 'active']);
        $table->addColumn('metadata', 'json', ['notnull' => false]);
        $table->addColumn('installed_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id', 'profile'], 'IDX_APPINST_DOMAIN');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_APPINST_DOMAIN');

        $table = $schema->createTable('supervisor_process');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('name', 'string', ['length' => 128]);
        $table->addColumn('command', 'text');
        $table->addColumn('working_directory', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('user_name', 'string', ['length' => 64]);
        $table->addColumn('num_procs', 'integer');
        $table->addColumn('auto_start', 'boolean');
        $table->addColumn('auto_restart', 'boolean');
        $table->addColumn('stop_timeout', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['domain_id', 'name'], 'supervisor_process_name');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_D0D5C81F115F0EE5');

        $table = $schema->createTable('site_log_source');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('log_type', 'string', ['length' => 32]);
        $table->addColumn('path', 'string', ['length' => 1024, 'notnull' => false]);
        $table->addColumn('rotation', 'string', ['length' => 32, 'notnull' => false]);
        $table->addColumn('enabled', 'boolean', ['default' => true]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id', 'log_type'], 'IDX_SLS_DOMAIN_TYPE');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_SLS_DOMAIN');
    }
}
