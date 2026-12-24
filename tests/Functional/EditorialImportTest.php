<?php

namespace App\Tests\Functional;

use App\Tests\Support\WebDatabaseTestCase;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261219180000;
use DoctrineMigrations\Version20261224130000;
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

    public function testFortunesArePublishedOnceInBothLanguagesWithBothPages(): void
    {
        $this->loadFixtures();
        $db = $this->em->getConnection();

        require_once __DIR__.'/../../migrations/Version20261224130000.php';
        for ($i = 0; $i < 2; ++$i) {
            $migration = new Version20261224130000($db, new NullLogger());
            $migration->up(new Schema());
            foreach ($migration->getSql() as $query) {
                $db->executeStatement($query->getStatement(), $query->getParameters());
            }
        }

        $games = [
            'tayni-zli-kovarni-zamisli' => ['bg' => 'Тайни зли коварни замисли', 'en' => 'Secret Plots & Wicked Schemes'],
            'ofis-kasmetcheta' => ['bg' => 'Офис късметчета', 'en' => 'Office Fortunes'],
        ];
        foreach ($games as $slug => $titles) {
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM quests WHERE slug = ?', [$slug]));
            foreach (['bg' => '/kuest/', 'en' => '/en/quest/'] as $lang => $prefix) {
                $base = '/worksheets/'.$lang.'/'.$slug;
                $title = $titles[$lang];
                $page = $this->client->request('GET', $prefix.$slug);
                self::assertResponseIsSuccessful();
                self::assertSelectorTextSame('h1', $title);
                self::assertSelectorCount(3, '.prose-quest ol li');
                self::assertSelectorNotExists('.translation-pending');
                self::assertSelectorExists('a[download][href="'.$base.'.pdf"]');
                self::assertSame([$base.'.png', $base.'-2.png'], $page->filter('.pdf-preview img')->extract(['src']));
                foreach ([$base.'.pdf', $base.'.png', $base.'-2.png', '/worksheets/'.$lang.'/thumb/'.$slug.'.png'] as $file) {
                    self::assertFileExists(__DIR__.'/../../public_html'.$file);
                }
                $this->client->request('GET', 'en' === $lang ? '/en/printable-games' : '/igri-za-razpechatvane');
                self::assertSelectorTextSame('#sheet-'.$slug.' h3', $title);
                self::assertSelectorTextContains('.print-cover a[download]', '22');
                self::assertSelectorExists('#sheet-'.$slug.' a[data-pages]');
                self::assertSelectorExists('#sheet-'.$slug.' a[href="'.$prefix.$slug.'"]');
            }
        }
    }
}
