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
        $this->addSql('CREATE TABLE tarot_meaning (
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
                $this->addSql('INSERT INTO tarot_meaning (card_id, reversed, name, keywords, meaning, task) VALUES (?, ?, ?, ?, ?, ?)',
                    [$id, $side, $card['name'], $row['keywords'], $row['meaning'], $row['task']]);
            }
        }

        $this->addSql('CREATE TABLE tarot_draw (
            user_id INT NOT NULL, draw_date DATE NOT NULL, card_id TINYINT UNSIGNED NOT NULL,
            reversed BOOLEAN NOT NULL, PRIMARY KEY (user_id, draw_date),
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB');

        $this->addSql('CREATE TABLE tarot_reading (
            user_id INT NOT NULL, draw_date DATE NOT NULL, card_id TINYINT UNSIGNED NOT NULL,
            reversed BOOLEAN NOT NULL, question VARCHAR(200) NOT NULL, answer TEXT DEFAULT NULL,
            model VARCHAR(128) NOT NULL, tokens INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL, attempts TINYINT UNSIGNED NOT NULL,
            busy_until DATETIME DEFAULT NULL, PRIMARY KEY (user_id, draw_date),
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $this->addSql('CREATE TABLE tarot_usage (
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
