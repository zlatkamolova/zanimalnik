<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** A one-time editorial addition to the live catalogue. Keep later edits in the back office. */
final class Version20261224130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Publish two printable fortune games in Bulgarian and English';
    }

    public function up(Schema $schema): void
    {
        // Empty installations get their sample paths and quests later, from app:seed.
        $path = $this->connection->fetchOne("SELECT id FROM paths WHERE slug = 'krivite-pateki'");
        if (!$path) {
            return;
        }

        $bg = [
            'title' => 'Тайни зли коварни замисли',
            'summary' => 'Изтегли си късметче и прочети хубавата новина на глас. После разгъни листчето. Оказва се, че съдбата е оставила цялата работа на теб.',
            'duration' => '10–20 минути',
            'materials' => 'Два листа А4, принтер, ножица и купа',
            'print_description' => '20 късметчета с дребен шрифт за игра на маса. Всеки получава предсказание и тайни указания как да го сбъдне.',
            'body' => <<<'HTML'
                <h2>Преди да седнете на масата</h2>
                <p>Играете поне двама. Разпечатай двете страници едностранно и изрежи лентите по плътните линии. Сложи всяка лента с текста нагоре. Сгъни дясната част върху средната, после прибери двете заедно зад лявата. Отпред трябва да се вижда само късметът. Разбъркай листчетата в купа.</p>
                <h2>Когато ти дойде редът</h2>
                <ol><li>Изтегли едно листче и прочети на глас какво те очаква.</li><li>Разгъни го и прочети останалото наум. Вече знаеш какво трябва да направиш.</li><li>Действай веднага, преди някой да се усети. После покажи листчето, дори ако планът ти се е провалил. Подай купата нататък.</li></ol>
                <p>Ако някой откаже да ти подаде солта, не го взимай навътре. Може току-що да ти е сбъднал късмета.</p>
                HTML,
        ];
        $en = [
            'title' => 'Secret Plots & Wicked Schemes',
            'summary' => 'Pick a fortune slip and read the good news aloud. Now unfold it. Turns out fate has left all the work to you.',
            'duration' => '10–20 minutes',
            'materials' => 'Two sheets of A4 paper, a printer, scissors and a bowl',
            'print_description' => '20 printable fortunes with a catch. Each player gets a prediction and secret instructions for making it come true at the table.',
            'body' => <<<'HTML'
                <h2>Before you sit down</h2>
                <p>You need at least two players. Print both pages single-sided and cut along the solid lines. Lay each strip face up. Fold the right panel over the middle one, then tuck both behind the left panel. Only the fortune should show on the front. Mix the slips in a bowl.</p>
                <h2>When it’s your turn</h2>
                <ol><li>Pick a slip and read your fortune aloud.</li><li>Unfold it and read the rest in silence. Now you know what you have to do.</li><li>Make your move before anyone catches on. Show everyone the slip, even if your plan went spectacularly wrong. Pass the bowl along.</li></ol>
                <p>If someone refuses to pass you the salt, don’t take it personally. They may have just made your fortune come true.</p>
                HTML,
        ];

        $this->publish((int) $path, 'tayni-zli-kovarni-zamisli', $bg, $en, ['s-priyateli', 'vkashti', 'bez-telefon']);

        $office = [
            'title' => 'Офис късметчета',
            'summary' => 'На кого ще вдигнат заплатата и кой ще получи служебна кола? Изтегли късметче с кафето и прочети условията, преди да си избереш цвят.',
            'duration' => 'Една кафе пауза',
            'materials' => 'Два листа А4, принтер, ножица и празна чаша за кафе',
            'print_description' => '20 късметчета за колеги с прогноза, условие за сбъдване и дребен шрифт. Подходящи за кафе пауза или фирмено парти.',
            'body' => <<<'HTML'
                <h2>Подготовка за повишение</h2>
                <p>Разпечатай двете страници едностранно и изрежи лентите по плътните линии. Сложи всяка лента с текста нагоре. Сгъни дясната част върху средната, а после прибери двете зад лявата. Остави само прогнозата отпред.</p>
                <h2>Условия за сбъдване</h2>
                <ol><li>Разбъркай късметчетата в празна чаша за кафе и я занеси при колегите.</li><li>Всеки тегли по едно и прочита прогнозата си на глас. Дайте си миг за завист.</li><li>Разгънете листчетата. Прочетете какво трябва да направите и каква е уловката. Който иска, може да пробва още днес.</li></ol>
                <p>Ако на някого се падне служебната кола, попитай го дали ще те закара след работа.</p>
                HTML,
        ];
        $officeEn = [
            'title' => 'Office Fortunes',
            'summary' => 'Who’s getting a pay rise? Who gets the company car? Pick a fortune with your coffee and read the fine print before you choose a colour.',
            'duration' => 'One coffee break',
            'materials' => 'Two sheets of A4 paper, a printer, scissors and an empty coffee mug',
            'print_description' => '20 printable fortunes for colleagues. Each comes with a prediction, a way to make it happen and a catch. Ideal for a coffee break or office party.',
            'body' => <<<'HTML'
                <h2>Preparing for promotion</h2>
                <p>Print both pages single-sided and cut along the solid lines. Lay each strip face up. Fold the right panel over the middle one, then tuck both behind the left panel. Leave just the prediction showing.</p>
                <h2>Terms and conditions</h2>
                <ol><li>Mix the slips in an empty coffee mug and take it over to your colleagues.</li><li>Take turns picking a slip and reading the prediction aloud. Allow a moment for envy.</li><li>Unfold the slips. Read out what you have to do and what the catch is. Try it today if you’re game.</li></ol>
                <p>If someone gets the company car, ask them for a lift home.</p>
                HTML,
        ];
        $this->publish((int) $path, 'ofis-kasmetcheta', $office, $officeEn, ['s-priyateli']);
    }

    private function publish(int $path, string $slug, array $bg, array $en, array $tags): void
    {
        if ($this->connection->fetchOne('SELECT id FROM quests WHERE slug = ?', [$slug])) {
            return;
        }

        $now = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Sofia')))->format('Y-m-d H:i:s');
        $this->addSql('INSERT INTO quests
            (path_id, slug, title, summary, duration, materials, print_description, body, difficulty,
             is_published, is_daily_eligible, published_at, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, ?, ?)',
            [$path, $slug, $bg['title'], $bg['summary'], $bg['duration'], $bg['materials'],
                $bg['print_description'], $bg['body'], $now, $now, $now]);
        foreach ($tags as $tag) {
            $this->addSql('INSERT INTO quest_tag (quest_id, tag_id)
                SELECT q.id, t.id FROM quests q CROSS JOIN tags t WHERE q.slug = ? AND t.slug = ?', [$slug, $tag]);
        }

        foreach ($bg as $field => $source) {
            $this->addSql("INSERT INTO english_translations (id, domain, source, translation)
                VALUES (?, 'content', ?, ?) ON DUPLICATE KEY UPDATE id = id",
                [hash('sha256', "content\0".$source), $source, $en[$field]]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Unpublish the quest in the back office to preserve journal entries.');
    }
}
