<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Shared\Database\InitialSchemaMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261225120300 extends InitialSchemaMigration
{
    public function getDescription(): string
    {
        return 'Siteler, sertifikalar ve erişim kuralları';
    }

    protected function createTables(Schema $schema): void
    {
        $table = $schema->createTable('basic_auth');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('user_name', 'string', ['length' => 64]);
        $table->addColumn('password', 'text');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);

        $table = $schema->createTable('vhost_template');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('name', 'string', ['length' => 64]);
        $table->addColumn('type', 'string', ['length' => 64]);
        $table->addColumn('template', 'text');
        $table->addColumn('is_custom', 'boolean');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['name'], 'UNIQ_AEB24235E237E06');

        $table = $schema->createTable('domain');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('account_id', 'integer');
        $table->addColumn('basic_auth_id', 'integer', ['notnull' => false]);
        $table->addColumn('active_certificate_id', 'integer', ['notnull' => false]);
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('type', 'string', ['length' => 64]);
        $table->addColumn('domain_name', 'string', ['length' => 128]);
        $table->addColumn('root_directory', 'string', ['length' => 255]);
        $table->addColumn('user', 'string', ['length' => 64]);
        $table->addColumn('user_password', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('ssh_keys', 'text', ['notnull' => false]);
        $table->addColumn('http_to_https', 'boolean');
        $table->addColumn('www_redirect', 'boolean');
        $table->addColumn('htaccess_rules', 'text', ['notnull' => false]);
        $table->addColumn('htaccess_enabled', 'boolean');
        $table->addColumn('additional_nginx_settings', 'text', ['notnull' => false]);
        $table->addColumn('page_speed_enabled', 'boolean');
        $table->addColumn('page_speed_settings', 'text', ['notnull' => false]);
        $table->addColumn('vhost_template', 'string', ['length' => 64]);
        $table->addColumn('site_isolation_enabled', 'boolean');
        $table->addColumn('reverse_proxy_url', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('varnish_cache', 'boolean');
        $table->addColumn('allow_traffic_from_cloudflare_only', 'boolean');
        $table->addColumn('waf_enabled', 'boolean', ['notnull' => false]);
        $table->addColumn('waf_rules_enabled', 'boolean', ['notnull' => false]);
        $table->addColumn('rate_limit_enabled', 'boolean', ['notnull' => false]);
        $table->addColumn('rate_limit_requests', 'integer', ['notnull' => false]);
        $table->addColumn('rate_limit_burst', 'integer', ['notnull' => false]);
        $table->addColumn('error_pages_enabled', 'boolean', ['notnull' => false]);
        $table->addColumn('error_pages', 'json', ['notnull' => false]);
        $table->addColumn('custom_headers_enabled', 'boolean', ['notnull' => false]);
        $table->addColumn('custom_headers', 'json', ['notnull' => false]);
        $table->addColumn('gzip_enabled', 'boolean', ['notnull' => false]);
        $table->addColumn('brotli_enabled', 'boolean', ['notnull' => false]);
        $table->addColumn('go_port', 'integer', ['notnull' => false]);
        $table->addColumn('web_suspended', 'boolean', ['default' => false]);
        $table->addColumn('runtime_options', 'json', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['active_certificate_id'], 'UNIQ_A7A91E0BA124A7FD');
        $table->addUniqueIndex(['basic_auth_id'], 'UNIQ_A7A91E0B6C181051');
        $table->addIndex(['account_id'], 'IDX_A7A91E0B9B6B5FBA');
        $table->addUniqueIndex(['user'], 'UNIQ_A7A91E0B8D93D649');
        $table->addUniqueIndex(['domain_name'], 'UNIQ_A7A91E0BF3FF5361');
        $table->addUniqueIndex(['go_port'], 'UNIQ_A7A91E0BF249CA50');
        $table->addForeignKeyConstraint('account', ['account_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_A7A91E0B9B6B5FBA');
        $table->addForeignKeyConstraint('basic_auth', ['basic_auth_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_A7A91E0B6C181051');
        $table->addForeignKeyConstraint('certificate', ['active_certificate_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_A7A91E0BA124A7FD');

        $table = $schema->createTable('certificate');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('type', 'string', ['length' => 16]);
        $table->addColumn('name', 'string', ['length' => 255]);
        $table->addColumn('domains', 'json');
        $table->addColumn('auto_renew', 'boolean');
        $table->addColumn('valid_until', 'datetime', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id'], 'IDX_219CDA4A115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_219CDA4A115F0EE5');

        $table = $schema->createTable('subdomain');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('host', 'string', ['length' => 128]);
        $table->addColumn('type', 'string', ['length' => 32]);
        $table->addColumn('root_directory', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('runtime_version', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('redirect_url', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('reverse_proxy_url', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('http_to_https', 'boolean');
        $table->addColumn('active', 'boolean');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['host'], 'UNIQ_C1D5962ECF2713FD');
        $table->addIndex(['domain_id'], 'IDX_C1D5962E115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_C1D5962E115F0EE5');

        $table = $schema->createTable('blocked_ip');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('ip', 'string', ['length' => 64]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id'], 'IDX_3B25854B115F0EE5');
        $table->addUniqueIndex(['domain_id', 'ip'], 'UNIQ_BLOCKED_IP_DOMAIN_IP');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_3B25854B115F0EE5');

        $table = $schema->createTable('blocked_bot');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('bot_name', 'string', ['length' => 128]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addIndex(['domain_id'], 'IDX_A550064A115F0EE5');
        $table->addUniqueIndex(['domain_id', 'bot_name'], 'UNIQ_BLOCKED_BOT_DOMAIN_NAME');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_A550064A115F0EE5');

        $table = $schema->createTable('ftp_user');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('uuid', 'string', ['length' => 36, 'default' => '']);
        $table->addColumn('domain_id', 'integer');
        $table->addColumn('created_at', 'datetime');
        $table->addColumn('updated_at', 'datetime');
        $table->addColumn('user_name', 'string', ['length' => 128]);
        $table->addColumn('password', 'string', ['length' => 255]);
        $table->addColumn('directory', 'string', ['length' => 255]);
        $table->addColumn('is_active', 'boolean');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uuid']);
        $table->addUniqueIndex(['user_name'], 'UNIQ_7637DEE324A232CF');
        $table->addIndex(['domain_id'], 'IDX_7637DEE3115F0EE5');
        $table->addForeignKeyConstraint('domain', ['domain_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_7637DEE3115F0EE5');
    }
}
