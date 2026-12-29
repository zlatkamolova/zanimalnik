<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add per-topic visibility and keep existing blog topics visible';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE walls ADD COLUMN IF NOT EXISTS is_visible TINYINT(1) NOT NULL DEFAULT 1');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE walls DROP COLUMN is_visible');
    }
}
