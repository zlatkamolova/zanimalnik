<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Seed\ExampleContent;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Blog: the text of a post is kept in the database (walls.body), so the admin can write more posts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE walls ADD body LONGTEXT DEFAULT NULL');

        // the text of the first post used to be a template file
        $this->addSql('UPDATE walls SET body = ? WHERE slug = ? AND body IS NULL', [ExampleContent::WALL_BODY, ExampleContent::WALL_SLUG]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE walls DROP body');
    }
}
