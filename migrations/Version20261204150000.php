<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entity\Setting;
use App\Seed\ExampleContent;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Errands ("Заръка"): the errand_answers table (what a person found, the note they got in exchange, when their own was handed on, hidden by hand), a paragraph in the privacy text';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE errand_answers (id INT AUTO_INCREMENT NOT NULL, secret CHAR(40) NOT NULL, task VARCHAR(30) NOT NULL, answer VARCHAR(500) NOT NULL, name VARCHAR(40) DEFAULT NULL, via VARCHAR(10) NOT NULL, ip_hash CHAR(64) NOT NULL, is_hidden TINYINT NOT NULL, created_at DATETIME NOT NULL, given_at DATETIME DEFAULT NULL, gift_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_D55D1BA697A95A83 (gift_id), INDEX idx_errand_answers_waiting (given_at, is_hidden, id), INDEX idx_errand_answers_sender (ip_hash, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE errand_answers ADD CONSTRAINT FK_D55D1BA697A95A83 FOREIGN KEY (gift_id) REFERENCES errand_answers (id) ON DELETE SET NULL');

        // the privacy text is edited in the admin, so the new paragraph is only added at its end, once
        $this->addSql(
            'UPDATE settings SET value = CONCAT(value, ?), updated_at = NOW() WHERE setting_key = ? AND value NOT LIKE ?',
            [ExampleContent::PRIVACY_ERRAND, Setting::PRIVACY_BODY, '%срещу заръка, не се публикува%'],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE errand_answers DROP FOREIGN KEY FK_D55D1BA697A95A83');
        $this->addSql('DROP TABLE errand_answers');
    }
}
