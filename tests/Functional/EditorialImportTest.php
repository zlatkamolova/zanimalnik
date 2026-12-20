<?php

namespace App\Tests\Functional;

use App\Tests\Support\WebDatabaseTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261219180000;
use Psr\Log\NullLogger;

final class EditorialImportTest extends WebDatabaseTestCase
{
    public function testOnlyReviewedPublicTextsAreImportedAndEditsSurvive(): void
    {
        $this->loadFixtures();
        $db = $this->em->getConnection();
        $source = 'Преди прага';
        $summary = 'Преди да влезеш на място, където не си бил, предскажи какво има вътре.';
        $db->update('quests', [
            'title' => $source,
            'summary' => $summary,
            'duration' => 'половин ден',
            'body' => '<p>Нов текст след редакцията.</p>',
        ], ['slug' => 'mnogolikata-duma']);
        $db->executeStatement("UPDATE quests SET title = 'Кадър под прикритие' WHERE is_published = 0");
        $db->executeStatement("UPDATE settings SET value = 'Чужд избор' WHERE setting_key = 'about.title'");
        $id = hash('sha256', "content\0".$source);
        $db->insert('english_translations', [
            'id' => $id, 'domain' => 'content', 'source' => $source, 'translation' => 'My own title',
        ]);

        require_once __DIR__.'/../../migrations/Version20261219180000.php';
        for ($i = 0; $i < 2; ++$i) {
            $migration = new Version20261219180000($db, new NullLogger());
            $migration->up(new Schema());
            foreach ($migration->getSql() as $query) {
                $db->executeStatement($query->getStatement(), $query->getParameters());
            }
        }

        $translations = $db->fetchAllKeyValue("SELECT source, translation FROM english_translations WHERE domain = 'content'");
        self::assertSame('My own title', $translations[$source]);
        self::assertSame('half a day', $translations['половин ден']);
        self::assertSame('Before you step into a place you’ve never been, predict what you’ll find inside.', $translations[$summary]);
        self::assertArrayNotHasKey('Кадър под прикритие', $translations);
        self::assertArrayNotHasKey('Чужд избор', $translations);
        self::assertArrayNotHasKey('<p>Нов текст след редакцията.</p>', $translations);

        $this->client->request('GET', '/en/quest/mnogolikata-duma');
        self::assertSelectorTextContains('h1', 'My own title');
        self::assertSelectorTextContains('main', 'half a day');
        self::assertSelectorTextContains('.translation-pending', 'English translation coming soon');
        $this->client->request('GET', '/kuest/mnogolikata-duma');
        self::assertSelectorTextContains('h1', $source);
    }
}
