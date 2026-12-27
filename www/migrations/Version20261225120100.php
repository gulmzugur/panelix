<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120100 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Panel kullanıcıları, erişim kodları ve hesaplar';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('timezone');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('timezone', 'string', ['length' => 64]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['timezone'], 'UNIQ_3701B2973701B297');

        $table = $schema->createTable('config');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('config_key', 'string', ['length' => 128]);
        $table->addColumn('config_value', 'text', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['config_key'], 'UNIQ_D48A2F7C95D1CAA6');

        $table = $schema->createTable('user');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('email', 'string', ['length' => 190]);
        $table->addColumn('first_name', 'string', ['length' => 64]);
        $table->addColumn('last_name', 'string', ['length' => 64]);
        $table->addColumn('roles', 'json');
        $table->addColumn('password', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('mfa_enabled', 'boolean');
        $table->addColumn('mfa_secret', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('uses_software_token', 'boolean');
        $table->addColumn('enabled', 'boolean');
        $table->addColumn('last_login', 'datetime', ['notnull' => false]);
        $table->addColumn('timezone', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('preferences', 'json', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['email'], 'UNIQ_8D93D649E7927C74');

        $table = $schema->createTable('api_token');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('user_id', 'integer', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('token', 'string', ['length' => 190]);
        $table->addColumn('prefix', 'string', ['length' => 14, 'notnull' => false]);
        $table->addColumn('encrypted', 'text', ['notnull' => false]);
        $table->addColumn('description', 'string', ['length' => 255]);
        $table->addColumn('expires_at', 'datetime', ['notnull' => false]);
        $table->addColumn('last_used_at', 'datetime', ['notnull' => false]);
        $table->addColumn('scopes', 'json', ['notnull' => false]);
        $table->addColumn('revoked_at', 'datetime', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['user_id'], 'IDX_7BA2F5EBA76ED395');
        $table->addUniqueIndex(['token'], 'UNIQ_API_TOKEN_TOKEN');
        $table->addForeignKeyConstraint('user', ['user_id'], ['id'], [], 'FK_7BA2F5EBA76ED395');

        $table = $schema->createTable('access_code');
        $table->addColumn('digest', 'string', ['length' => 64]);
        $table->addColumn('purpose', 'string', ['length' => 12]);
        $table->addColumn('subject', 'string', ['length' => 32]);
        $table->addColumn('credential', 'string', ['length' => 64]);
        $table->addColumn('expires', 'integer');
        $table->setPrimaryKey(['digest']);
        $table->addIndex(['purpose', 'subject'], 'idx_access_code_purpose_subject');

        $table = $schema->createTable('hosting_plan');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('name', 'string', ['length' => 128]);
        $table->addColumn('limits', 'json', ['notnull' => false]);
        $table->addColumn('features', 'json', ['notnull' => false]);
        $table->addColumn('enabled', 'boolean', ['default' => true]);
        $table->addColumn('created_at', 'datetime');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);

        $table = $schema->createTable('account');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('name', 'string', ['length' => 128]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('disk_quota_bytes', 'integer', ['notnull' => false]);
        $table->addColumn('bandwidth_limit_bytes', 'integer', ['notnull' => false]);
        $table->addColumn('cpu_quota_percent', 'integer', ['notnull' => false]);
        $table->addColumn('ram_quota_bytes', 'integer', ['notnull' => false]);
        $table->addColumn('max_processes', 'integer', ['notnull' => false]);
        $table->addColumn('max_domains', 'integer', ['notnull' => false]);
        $table->addColumn('max_mailboxes', 'integer', ['notnull' => false]);
        $table->addColumn('max_databases', 'integer', ['notnull' => false]);
        $table->addColumn('max_containers', 'integer', ['notnull' => false]);
        $table->addColumn('notes', 'text', ['notnull' => false]);
        $table->addColumn('preferences', 'json', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);

        $table = $schema->createTable('account_user');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('account_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('email', 'string', ['length' => 190]);
        $table->addColumn('first_name', 'string', ['length' => 64]);
        $table->addColumn('last_name', 'string', ['length' => 64]);
        $table->addColumn('password', 'string', ['length' => 255]);
        $table->addColumn('role', 'string', ['length' => 64]);
        $table->addColumn('enabled', 'boolean');
        $table->addColumn('last_login', 'datetime', ['notnull' => false]);
        $table->addColumn('preferences', 'json', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['email'], 'UNIQ_10051E3E7927C74');
        $table->addIndex(['account_id'], 'IDX_10051E39B6B5FBA');
        $table->addForeignKeyConstraint('account', ['account_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_10051E39B6B5FBA');

        $table = $schema->createTable('ssh_user');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('account_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('user_name', 'string', ['length' => 128]);
        $table->addColumn('ssh_keys', 'text', ['notnull' => false]);
        $table->addColumn('password', 'string', ['length' => 255, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['user_name'], 'UNIQ_684E5FD424A232CF');
        $table->addIndex(['account_id'], 'IDX_684E5FD49B6B5FBA');
        $table->addForeignKeyConstraint('account', ['account_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_684E5FD49B6B5FBA');
    }
}
