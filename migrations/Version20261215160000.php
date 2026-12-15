<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215160000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS tarot_guest_reading (
            draw_date DATE NOT NULL, browser_hash BINARY(32) NOT NULL, ip_hash BINARY(32) NOT NULL,
            card_id TINYINT UNSIGNED NOT NULL, reversed BOOLEAN NOT NULL,
            question VARCHAR(200) NOT NULL, answer TEXT DEFAULT NULL,
            model VARCHAR(128) NOT NULL, tokens INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL, attempts TINYINT UNSIGNED NOT NULL,
            busy_until DATETIME DEFAULT NULL, PRIMARY KEY (draw_date, browser_hash),
            UNIQUE KEY guest_network (draw_date, ip_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE tarot_guest_reading');
    }
}
