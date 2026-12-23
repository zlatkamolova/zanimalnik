<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Optional English worksheet and catalogue description, guest readings limited by browser';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE quests ADD COLUMN IF NOT EXISTS pdf_en_path VARCHAR(255) DEFAULT NULL, ADD COLUMN IF NOT EXISTS print_description VARCHAR(400) DEFAULT NULL');
        // Keep the nullable column for the previous release during deployment.
        $this->addSql('ALTER TABLE tarot_guest_reading DROP INDEX IF EXISTS guest_network, MODIFY ip_hash BINARY(32) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT 1 FROM tarot_guest_reading WHERE ip_hash IS NULL LIMIT 1'), 'Wait for guest readings to expire before restoring the network limit.');
        $this->addSql('ALTER TABLE tarot_guest_reading MODIFY ip_hash BINARY(32) NOT NULL, ADD UNIQUE KEY guest_network (draw_date, ip_hash)');
        $this->addSql('ALTER TABLE quests DROP pdf_en_path, DROP print_description');
    }
}
