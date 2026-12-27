<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120700 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Ağ, güvenlik duvarı ve posta hizmetleri';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('cloudflare_zone');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('zone_id', 'string', ['length' => 32]);
        $table->addColumn('zone_name', 'string', ['length' => 128]);
        $table->addColumn('always_use_https', 'boolean');
        $table->addColumn('automatic_https_rewrites', 'boolean');
        $table->addColumn('ssl_mode', 'string', ['length' => 16]);
        $table->addColumn('development_mode', 'boolean');
        $table->addColumn('dnssec_enabled', 'boolean');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['zone_id'], 'UNIQ_351290049F2C3FAB');
        $table->addUniqueIndex(['domain_id'], 'UNIQ_35129004115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_35129004115F0EE5');

        $table = $schema->createTable('firewall_rule');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('type', 'string', ['length' => 64]);
        $table->addColumn('port', 'string', ['length' => 64]);
        $table->addColumn('protocol', 'string', ['length' => 8]);
        $table->addColumn('source_ip', 'string', ['length' => 64]);
        $table->addColumn('is_active', 'boolean');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['protocol', 'port', 'source_ip'], 'uniq_firewall_rule');

        $table = $schema->createTable('mail_domain');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain', 'string', ['length' => 253]);
        $table->addColumn('active', 'boolean');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['domain'], 'UNIQ_7A90A160A7A91E0B');

        $table = $schema->createTable('mailbox');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('mail_domain_id', 'integer');
        $table->addColumn('local_part', 'string', ['length' => 64]);
        $table->addColumn('password_hash', 'string', ['length' => 255]);
        $table->addColumn('active', 'boolean');
        $table->addColumn('quota_bytes', 'bigint');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['mail_domain_id'], 'IDX_A69FE20B69851086');
        $table->addUniqueIndex(['mail_domain_id', 'local_part'], 'UNIQ_MAILBOX_DOMAIN_LOCAL_PART');
        $table->addForeignKeyConstraint('mail_domain', ['mail_domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_A69FE20B69851086');

        $table = $schema->createTable('mail_alias');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('mail_domain_id', 'integer');
        $table->addColumn('source_local_part', 'string', ['length' => 64]);
        $table->addColumn('destination', 'string', ['length' => 255]);
        $table->addColumn('active', 'boolean');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['mail_domain_id'], 'IDX_D5AFC9FB69851086');
        $table->addUniqueIndex(['mail_domain_id', 'source_local_part'], 'UNIQ_MAIL_ALIAS_DOMAIN_SOURCE');
        $table->addForeignKeyConstraint('mail_domain', ['mail_domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_D5AFC9FB69851086');
    }
}
