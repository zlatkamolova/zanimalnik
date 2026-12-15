<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215180000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tarot_reading
            ADD COLUMN IF NOT EXISTS personal_note TEXT DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS rating VARCHAR(12) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tarot_reading DROP COLUMN rating, DROP COLUMN personal_note');
    }
}
