<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217110000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // Match the host's actual signedness. The reading has a composite primary key.
        $column = $this->connection->fetchOne("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tarot_reading' AND COLUMN_NAME = 'user_id'");
        if (!preg_match('/^(tinyint|smallint|mediumint|int|bigint)(?:\(\d+\))?( unsigned)?$/iD', (string) $column, $type)) {
            throw new \RuntimeException('Expected an integer tarot_reading.user_id');
        }
        $userType = $type[1].($type[2] ?? '');
        $this->addSql("CREATE TABLE IF NOT EXISTS tarot_followup (
            user_id $userType NOT NULL, draw_date DATE NOT NULL,
            guess VARCHAR(200) NOT NULL, prediction TEXT DEFAULT NULL,
            outcome VARCHAR(300) DEFAULT NULL, decided_at DATETIME DEFAULT NULL,
            score_snapshot TEXT DEFAULT NULL, reaction TEXT DEFAULT NULL,
            model VARCHAR(128) DEFAULT NULL, tokens INT UNSIGNED NOT NULL DEFAULT 0,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, busy_until DATETIME DEFAULT NULL,
            PRIMARY KEY (user_id, draw_date),
            FOREIGN KEY (user_id, draw_date) REFERENCES tarot_reading (user_id, draw_date) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE tarot_reading r JOIN tarot_followup f USING (user_id, draw_date) SET r.rating = NULL');
        $this->addSql('DROP TABLE tarot_followup');
    }
}
