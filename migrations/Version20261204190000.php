<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204190000 extends AbstractMigration
{
    /**
     * The first round of "Заръка": one note per errand, written by the site and signed with its own name
     * (which visitors cannot use), so that the first people who answer receive something.
     * Each is handed on once, like every other note, and then they are gone.
     */
    private const FIRST_NOTES = [
        'prozorets' => 'Най-далечното е една антена на хълма. Вечер ѝ свети червена лампа и по нея познавам, че се е стъмнило.',
        'tishina' => 'Най-тихото беше тиктакането на часовник в другата стая. Не знаех, че се чува чак оттук.',
        'dzhob' => 'Касова бележка, сгъната на четири, вече напълно избеляла. Нося я от пролетта и не помня за какво е.',
        'studeno' => 'Дръжката на прозореца. По-студена е и от плочките на пода, а тях ги смятах за шампиони.',
        'nebe' => 'Като вода, в която някой току-що е измил четка с бяла боя.',
        'miris' => 'На препечен хляб и на съвсем малко прах от радиатора. Мирише на сутрин, която не бърза.',
        'krachki' => 'Четиринайсет крачки. На седмата винаги заобикалям един и същ стол.',
        'obuvki' => 'Че е валяло, че съм бързал и че в събота съм ходил някъде, където има трева.',
        'svetlina' => 'От лампата над масата. Освен страницата осветява и една чаша с изстинал чай, която бях забравил.',
        'lyava-raka' => 'На подпис на много уморен паяк. Но последната буква излезе почти красива.',
        'rastenie' => 'Листата му са дебели и хладни, като малки зелени лъжички. Расте накриво, към прозореца.',
        'chas' => 'Казах си, че е четири и половина. Беше пет без десет. Светлината ме излъга с двайсет минути.',
        'tavan' => 'Една тънка пукнатина, която тръгва от ъгъла и прилича на река върху карта. Досега не я бях виждал.',
        'voda' => 'Двама души на спирката, които се смееха на нещо в един телефон. Автобусът дойде и те не го видяха.',
    ];

    public function getDescription(): string
    {
        return 'Errands: a note is handed on only after approval (is_approved), notes of a logged-in author are kept in the profile (user_id), the hash of the address may be forgotten (ip_hash nullable); the first notes, written by the site';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE errand_answers ADD user_id INT DEFAULT NULL, ADD is_approved TINYINT NOT NULL, CHANGE ip_hash ip_hash CHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE errand_answers ADD CONSTRAINT FK_D55D1BA6A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_D55D1BA6A76ED395 ON errand_answers (user_id)');

        foreach (self::FIRST_NOTES as $task => $answer) {
            $this->addSql(
                'INSERT INTO errand_answers (secret, task, answer, name, via, ip_hash, is_approved, is_hidden, created_at) VALUES (?, ?, ?, ?, ?, NULL, 1, 0, NOW())',
                [bin2hex(random_bytes(20)), $task, $answer, 'Занималник', 'form'],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE errand_answers DROP FOREIGN KEY FK_D55D1BA6A76ED395');
        $this->addSql('DROP INDEX IDX_D55D1BA6A76ED395 ON errand_answers');
        $this->addSql("UPDATE errand_answers SET ip_hash = '' WHERE ip_hash IS NULL");
        $this->addSql('ALTER TABLE errand_answers DROP user_id, DROP is_approved, CHANGE ip_hash ip_hash CHAR(64) NOT NULL');
    }
}
