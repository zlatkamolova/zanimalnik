<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217190000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // Old totals include retries and reactions. They cannot reconstruct the original question count.
        $this->addSql('ALTER TABLE tarot_usage
            ADD COLUMN IF NOT EXISTS guest_questions INT UNSIGNED NOT NULL DEFAULT 0,
            ADD COLUMN IF NOT EXISTS member_questions INT UNSIGNED NOT NULL DEFAULT 0,
            ADD COLUMN IF NOT EXISTS input_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
            ADD COLUMN IF NOT EXISTS output_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tarot_usage DROP guest_questions, DROP member_questions, DROP input_tokens, DROP output_tokens');
    }
}
