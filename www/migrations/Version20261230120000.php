<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230120000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE ai_provider ADD COLUMN preferences TEXT NOT NULL DEFAULT '{}'");
        $this->addSql("CREATE TABLE ai_activity (
            id INTEGER PRIMARY KEY, created INTEGER NOT NULL, tenant TEXT NOT NULL, scope TEXT NOT NULL,
            provider TEXT NOT NULL, model TEXT NOT NULL, kind TEXT NOT NULL, chat TEXT NOT NULL,
            action TEXT NOT NULL, approval TEXT NOT NULL, target TEXT NOT NULL, parameters TEXT NOT NULL,
            state TEXT NOT NULL, tokens INTEGER NOT NULL DEFAULT 0, estimated INTEGER NOT NULL DEFAULT 0,
            reserved INTEGER NOT NULL DEFAULT 0, latency INTEGER NOT NULL DEFAULT 0, cost REAL, result TEXT NOT NULL DEFAULT '')");
        $this->addSql('CREATE INDEX ai_activity_tenant ON ai_activity(tenant,created)');
        $this->addSql('CREATE INDEX ai_activity_scope ON ai_activity(scope,created)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ai_activity');
        $this->addSql('ALTER TABLE ai_provider DROP COLUMN preferences');
    }
}
