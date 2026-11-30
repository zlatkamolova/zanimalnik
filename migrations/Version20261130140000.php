<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entity\Setting;
use App\Seed\ExampleContent;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal notes can be shown under their quest (is_public) and taken down by the admin (is_hidden); the privacy text says so';
    }

    public function up(Schema $schema): void
    {
        // every existing entry stays private
        $this->addSql('ALTER TABLE journal_entries ADD is_public TINYINT DEFAULT 0 NOT NULL, ADD is_hidden TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('CREATE INDEX idx_journal_public ON journal_entries (quest_id, is_public, is_hidden)');

        // the privacy text is edited in the admin: swap the old "only you" paragraph if it is still there…
        $this->addSql(
            'UPDATE settings SET value = REPLACE(value, ?, ?), updated_at = NOW() WHERE setting_key = ?',
            [ExampleContent::PRIVACY_JOURNAL_OLD, ExampleContent::PRIVACY_JOURNAL_NEW, Setting::PRIVACY_BODY],
        );
        // …and if it was reworded, add the news as a section at the end, once
        $this->addSql(
            'UPDATE settings SET value = CONCAT(value, ?), updated_at = NOW() WHERE setting_key = ? AND value NOT LIKE ?',
            [ExampleContent::PRIVACY_JOURNAL_APPENDIX, Setting::PRIVACY_BODY, '%Покажи бележката под куеста%'],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_journal_public ON journal_entries');
        $this->addSql('ALTER TABLE journal_entries DROP is_public, DROP is_hidden');
    }
}
