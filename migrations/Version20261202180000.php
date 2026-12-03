<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bureau of certificates: the certificates table (number, secret key, texts, design, orientation and solemn text chosen by the visitor, advice of the check, hidden by hand)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE certificates (id INT AUTO_INCREMENT NOT NULL, secret CHAR(40) NOT NULL, name VARCHAR(40) NOT NULL, action VARCHAR(200) NOT NULL, design VARCHAR(20) NOT NULL, orientation VARCHAR(20) NOT NULL, legal VARCHAR(20) DEFAULT NULL, status VARCHAR(20) NOT NULL, verdict_reason VARCHAR(200) DEFAULT NULL, is_hidden TINYINT NOT NULL, created_at DATETIME NOT NULL, checked_at DATETIME DEFAULT NULL, INDEX idx_certificates_status (status, id), INDEX idx_certificates_public (is_hidden, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE certificates');
    }
}
