<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217200000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // Preserve the existing posts' API access. All new posts require an explicit opt-in.
        $this->addSql('ALTER TABLE walls ADD COLUMN IF NOT EXISTS api_enabled TINYINT(1) NOT NULL DEFAULT 1');
        $this->addSql('ALTER TABLE walls ALTER COLUMN api_enabled SET DEFAULT 0');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE walls DROP api_enabled');
    }
}
