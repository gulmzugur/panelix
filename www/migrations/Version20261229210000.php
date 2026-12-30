<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Duraklatılan UFW kurallarının açıklamalarını sakla';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firewall_rule ADD COLUMN rule_comment TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE firewall_rule DROP COLUMN rule_comment');
    }
}
