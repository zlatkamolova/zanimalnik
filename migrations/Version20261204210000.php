<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entity\Setting;
use App\Seed\ExampleContent;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Certificates of a logged-in visitor are kept with the account (certificates.user_id), a paragraph in the privacy text';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE certificates ADD user_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE certificates ADD CONSTRAINT FK_8D26FB5FA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_8D26FB5FA76ED395 ON certificates (user_id)');

        // the privacy text is edited in the admin, so the new paragraph is only added at its end, once
        $this->addSql(
            'UPDATE settings SET value = CONCAT(value, ?), updated_at = NOW() WHERE setting_key = ? AND value NOT LIKE ?',
            [ExampleContent::PRIVACY_OWN_CERTIFICATES, Setting::PRIVACY_BODY, '%Удостоверения в профила%'],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE certificates DROP FOREIGN KEY FK_8D26FB5FA76ED395');
        $this->addSql('DROP INDEX IDX_8D26FB5FA76ED395 ON certificates');
        $this->addSql('ALTER TABLE certificates DROP user_id');
    }
}
