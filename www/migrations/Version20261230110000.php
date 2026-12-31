<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230110000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ai_provider (
            scope TEXT NOT NULL, id TEXT NOT NULL, kind TEXT NOT NULL, model TEXT NOT NULL,
            label TEXT NOT NULL, credentials TEXT NOT NULL, PRIMARY KEY(scope,id))');
        $this->addSql('CREATE TABLE ai_chat (
            scope TEXT NOT NULL, id TEXT NOT NULL, provider TEXT NOT NULL, title TEXT NOT NULL,
            history TEXT NOT NULL, revision INTEGER NOT NULL, updated INTEGER NOT NULL,
            PRIMARY KEY(scope,id), FOREIGN KEY(scope,provider) REFERENCES ai_provider(scope,id) ON DELETE CASCADE)');
        $this->addSql('CREATE INDEX ai_recent ON ai_chat(scope,updated)');
        $this->addSql('CREATE TRIGGER ai_cleanup AFTER DELETE ON ai_provider BEGIN
            DELETE FROM ai_chat WHERE scope=OLD.scope AND provider=OLD.id; END');
        foreach (['user', 'account_user', 'account'] as $table) {
            $condition = match ($table) {
                'user' => "scope = 'root:' || OLD.uuid",
                'account_user' => "substr(scope,38) = OLD.uuid",
                'account' => "substr(scope,1,36) = OLD.uuid",
            };
            $this->addSql("CREATE TRIGGER ai_remove_$table AFTER DELETE ON $table BEGIN
                DELETE FROM ai_provider WHERE $condition; END");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['user', 'account_user', 'account'] as $table) {
            $this->addSql("DROP TRIGGER ai_remove_$table");
        }
        $this->addSql('DROP TABLE ai_chat');
        $this->addSql('DROP TABLE ai_provider');
    }
}
