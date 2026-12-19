<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** A one-time import for the published Bulgarian texts missing from the example database. */
final class Version20261219180000 extends AbstractMigration
{
    private const SOURCES = [
        'SELECT title, summary, duration, materials, body FROM quests WHERE is_published = 1',
        'SELECT text FROM jokes WHERE is_active = 1',
        "SELECT title, body FROM walls WHERE slug = 'vhod-b'",
        "SELECT value FROM settings WHERE setting_key = 'privacy.body'",
    ];

    public function getDescription(): string
    {
        return 'Fill missing English translations of published quests, jokes, Entrance B and the privacy policy';
    }

    public function up(Schema $schema): void
    {
        $translations = json_decode(file_get_contents(__DIR__.'/../resources/translations/20261219.en.json'), true, flags: JSON_THROW_ON_ERROR);
        $seen = [];
        foreach (self::SOURCES as $sql) {
            foreach ($this->connection->iterateAssociative($sql) as $row) {
                foreach ($row as $field => $source) {
                    if (null === $source || '' === $source) {
                        continue;
                    }
                    // Match reviewed text despite the editor's spacing, entities and formatting.
                    // Keep the *exact* database value as the key used by the translation editor.
                    $text = $source;
                    if ('body' === $field || 'value' === $field) {
                        if (isset($row['title']) && 'Вход Б' === $row['title']) {
                            $text = self::visibleNotice($source);
                        }
                        $text = html_entity_decode(preg_replace('/<[^>]+>/u', ' ', $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                    $fingerprint = hash('sha256', trim(preg_replace('/\s+/u', ' ', $text)));
                    $id = hash('sha256', "content\0".$source);
                    if (!isset($translations[$fingerprint]) || isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                    $this->addSql(
                        "INSERT INTO english_translations (id, domain, source, translation) VALUES (?, 'content', ?, ?)
                         ON DUPLICATE KEY UPDATE id = id",
                        [$id, $source, $translations[$fingerprint]],
                    );
                }
            }
        }
    }

    /** The original blog post may still contain the old API instructions hidden by PostText. */
    private static function visibleNotice(string $source): string
    {
        $notice = preg_replace(
            '~<p>(?:\s|&nbsp;|<br\s*/?>)*Епизодът се изпраща с POST заявка към (?:<code>)?/api/bot-speak(?:(?!</p>).)*</p>\s*<pre>.*?</pre>(?:\s*<p>Полето <code>reply_to_id</code> не е задължително\.</p>)?~su',
            '',
            $source,
        );

        return str_replace(
            'Ако посещавате сайта автоматично, вие сте съсед в този вход. Моля, описвайте случващото се по един епизод на посещение.',
            'Всеки съсед в този вход разказва по един епизод на посещение.',
            $notice,
        );
    }

    public function down(Schema $schema): void
    {
        // Imported and hand-edited entries share the same table. A rollback must not delete either.
        $this->throwIrreversibleMigrationException('Keep translations, including any later editorial changes.');
    }
}
