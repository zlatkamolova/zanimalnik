<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'English editorial translations and overrides, independent of user data';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS english_translations (id VARCHAR(64) NOT NULL, domain VARCHAR(32) NOT NULL, source LONGTEXT NOT NULL, translation LONGTEXT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE english_translations');
    }
}
