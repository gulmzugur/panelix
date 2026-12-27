<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120800 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Sunucu ve site ölçümleri';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('instance_cpu');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('value', 'integer');
        $table->addColumn('details', 'json', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['created_at'], 'ix_instance_cpu_created_at');

        $table = $schema->createTable('instance_disk_usage');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('file_system', 'string', ['length' => 64]);
        $table->addColumn('used_bytes', 'bigint');
        $table->addColumn('available_bytes', 'bigint');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['created_at'], 'ix_instance_disk_usage_created_at');

        $table = $schema->createTable('instance_load_average');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('load1', 'float');
        $table->addColumn('load5', 'float');
        $table->addColumn('load15', 'float');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['created_at'], 'ix_instance_load_average_created_at');

        $table = $schema->createTable('instance_memory');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('used', 'bigint');
        $table->addColumn('available', 'bigint');
        $table->addColumn('swap_used', 'bigint', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['created_at'], 'ix_instance_memory_created_at');

        $table = $schema->createTable('instance_network');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('rx_bytes', 'bigint');
        $table->addColumn('tx_bytes', 'bigint');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['created_at'], 'ix_instance_network_created_at');

        $table = $schema->createTable('domain_bandwidth');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('day', 'date');
        $table->addColumn('rx_bytes', 'bigint');
        $table->addColumn('tx_bytes', 'bigint');
        $table->addColumn('inode', 'bigint', ['notnull' => false]);
        $table->addColumn('log_offset', 'bigint', ['default' => 0]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id'], 'IDX_6C790721115F0EE5');
        $table->addUniqueIndex(['domain_id', 'day'], 'UNIQ_DOMAIN_BANDWIDTH_DOMAIN_DAY');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_6C790721115F0EE5');

        $table = $schema->createTable('domain_resource_usage');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('cpu_percent', 'integer');
        $table->addColumn('memory_bytes', 'bigint');
        $table->addColumn('process_count', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id'], 'IDX_CC1B8F42115F0EE5');
        $table->addIndex(['created_at'], 'ix_domain_resource_usage_created_at');
        $table->addIndex(['domain_id', 'created_at'], 'IDX_DOMAIN_RESOURCE_USAGE_DOMAIN_TIME');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_CC1B8F42115F0EE5');

        $table = $schema->createTable('site_check');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('measured_at', 'integer');
        $table->addColumn('duration_ms', 'integer');
        $table->addColumn('http_status', 'integer', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['measured_at', 'domain_id']);
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE']);
    }
}
