<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215120000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // users was created with the host's default engine. Keep the budget and
        // personal records transactional even when users cannot be an FK parent.
        $parent = $this->connection->fetchAssociative("SELECT t.ENGINE AS storage_engine, c.COLUMN_TYPE AS id_type
            FROM information_schema.TABLES t JOIN information_schema.COLUMNS c
                ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
            WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = 'users' AND c.COLUMN_NAME = 'id'");
        if (!$parent || !preg_match('/^(tinyint|smallint|mediumint|int|bigint)(?:\(\d+\))?( unsigned)?$/iD', $parent['id_type'], $type)) {
            throw new \RuntimeException('Expected an integer users.id before installing tarot');
        }
        $userType = $type[1].($type[2] ?? '');
        $foreignKey = 'innodb' === strtolower($parent['storage_engine'])
            ? ', FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE'
            : '';

        // MariaDB commits DDL immediately. A previous run may have seeded some or all of the deck.
        $this->addSql('CREATE TABLE IF NOT EXISTS tarot_meaning (
            card_id TINYINT UNSIGNED NOT NULL, reversed BOOLEAN NOT NULL,
            name VARCHAR(80) NOT NULL, keywords VARCHAR(255) NOT NULL,
            meaning TEXT NOT NULL, task TEXT NOT NULL,
            PRIMARY KEY (card_id, reversed)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $cards = json_decode(file_get_contents(__DIR__.'/../resources/tarot/cards.json'), true, flags: JSON_THROW_ON_ERROR);
        if (array_keys($cards) !== range(0, 77)) {
            throw new \LogicException('Expected 78 cards');
        }
        foreach ($cards as $id => $card) {
            foreach (['upright', 'reversed'] as $side => $key) {
                $row = $card[$key];
                $this->addSql('INSERT INTO tarot_meaning (card_id, reversed, name, keywords, meaning, task) VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE card_id = card_id',
                    [$id, $side, $card['name'], $row['keywords'], $row['meaning'], $row['task']]);
            }
        }

        $this->addSql('CREATE TABLE IF NOT EXISTS tarot_draw (
            user_id '.$userType.' NOT NULL, draw_date DATE NOT NULL, card_id TINYINT UNSIGNED NOT NULL,
            reversed BOOLEAN NOT NULL, PRIMARY KEY (user_id, draw_date)'.$foreignKey.'
        ) ENGINE=InnoDB');

        $this->addSql('CREATE TABLE IF NOT EXISTS tarot_reading (
            user_id '.$userType.' NOT NULL, draw_date DATE NOT NULL, card_id TINYINT UNSIGNED NOT NULL,
            reversed BOOLEAN NOT NULL, question VARCHAR(200) NOT NULL, answer TEXT DEFAULT NULL,
            model VARCHAR(128) NOT NULL, tokens INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL, attempts TINYINT UNSIGNED NOT NULL,
            busy_until DATETIME DEFAULT NULL, PRIMARY KEY (user_id, draw_date)'.$foreignKey.'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $this->addSql('CREATE TABLE IF NOT EXISTS tarot_usage (
            draw_date DATE PRIMARY KEY, requests INT UNSIGNED NOT NULL DEFAULT 0,
            tokens BIGINT UNSIGNED NOT NULL DEFAULT 0
        ) ENGINE=InnoDB');
    }

    public function down(Schema $schema): void
    {
        foreach (['tarot_usage', 'tarot_reading', 'tarot_draw', 'tarot_meaning'] as $table) {
            $this->addSql('DROP TABLE '.$table);
        }
    }
}
