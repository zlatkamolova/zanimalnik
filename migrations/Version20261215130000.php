<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215130000 extends AbstractMigration
{
    private const BEFORE = 'Без вход сайтът не записва бисквитки от сървъра; знакът на деня';
    private const AFTER = 'Без вход „Карта на деня“ пази избора за деня в бисквитка. Знакът на деня';

    public function up(Schema $schema): void
    {
        $this->replace(self::BEFORE, self::AFTER);
    }

    public function down(Schema $schema): void
    {
        $this->replace(self::AFTER, self::BEFORE);
    }

    private function replace(string $old, string $new): void
    {
        $this->addSql('UPDATE settings SET value = REPLACE(value, ?, ?), updated_at = NOW()
            WHERE setting_key = ? AND value LIKE ?', [$old, $new, 'privacy.body', '%'.$old.'%']);
    }
}
