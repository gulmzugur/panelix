<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

abstract class InitialSchemaMigration extends AbstractMigration
{
    // SQLite evaluates this expression separately for each row.
    private const UUID_V4 = <<<'SQL'
        lower(hex(randomblob(4)) || '-' || hex(randomblob(2)) || '-4' ||
            substr(hex(randomblob(2)), 2) || '-' || substr('89ab', 1 + (random() & 3), 1) ||
            substr(hex(randomblob(2)), 2) || '-' || hex(randomblob(6)))
        SQL;

    abstract protected function createTables(Schema $schema): void;

    final public function up(Schema $schema): void
    {
        // Queue the table definitions before their SQLite triggers in the same transaction.
        $initial = new Schema();
        $this->createTables($initial);
        foreach ($initial->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->addSql($sql);
        }

        // ORM entities generate UUIDs before persistence. Direct SQL inserts need a fallback.
        $uuid = self::UUID_V4;
        foreach ($initial->getTables() as $table) {
            if (!$table->hasColumn('uuid')) {
                continue;
            }

            $name = $table->getName();
            $this->addSql(<<<SQL
                CREATE TRIGGER assign_{$name}_uuid AFTER INSERT ON "$name"
                WHEN NEW.uuid = ''
                BEGIN
                    UPDATE "$name" SET uuid = $uuid WHERE id = NEW.id;
                END
                SQL);
        }
    }

    final public function down(Schema $schema): void
    {
        $initial = new Schema();
        $this->createTables($initial);
        foreach (array_reverse($initial->getTables()) as $table) {
            $schema->dropTable($table->getName());
        }
    }
}
