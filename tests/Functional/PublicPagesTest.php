<?php

namespace App\Tests\Functional;

use App\Entity\Joke;
use App\Entity\Quest;
use App\Tests\Support\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class PublicPagesTest extends WebDatabaseTestCase
{
    /** Latin words that are fine on a Bulgarian page. */
    private const ALLOWED_LATIN = ['EN', 'English', 'OpenAI', 'PDF', 'IP', 'zanimalnik', 'com', 'QR', 'buro'];

    public static function pages(): iterable
    {
        yield 'начало' => ['/'];
        yield 'всички куестове' => ['/kuesti'];
        yield 'филтрирани' => ['/kuesti?pateka=slovo&trudnost=2&tag=s-tefter'];
        yield 'пътека Взор' => ['/pateki/vzor'];
        yield 'пътека Кривите пътеки' => ['/pateki/krivite-pateki'];
        yield 'игри за разпечатване' => ['/igri-za-razpechatvane'];
        yield 'игри за двама' => ['/igri-za-dvama'];
        yield 'идеи срещу скука' => ['/kakvo-da-pravya-kogato-mi-e-skuchno'];
        yield 'куест с PDF' => ['/kuest/mnogolikata-duma'];
        yield 'куест на кръстопът' => ['/kuest/nov-pat-kam-vkashti'];
        yield 'шега на деня' => ['/shega-na-denya'];
        yield 'всички шеги' => ['/shegi'];
        yield 'за сайта' => ['/za-sajta'];
        yield 'поверителност' => ['/poveritelnost'];
        yield 'вход' => ['/vhod'];
        yield 'регистрация' => ['/registratsiya'];
        yield 'забравена парола' => ['/zabravena-parola'];
        yield 'бюро за удостоверения' => ['/udostoverenia'];
        yield 'регистър на удостоверенията' => ['/udostoverenia/registar'];
        yield 'страницата на бюрото вместо удостоверение' => ['/u/1'];
        yield 'виртуална врачка' => ['/virtualna-vrachka'];
        yield 'карта на деня' => ['/karta-na-denya'];
        yield 'заръка на деня' => ['/zaraka'];
        yield 'заръка по ключ' => ['/zaraka/dzhob'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadFixtures();
    }

    #[DataProvider('pages')]
    public function testPageWorksAndHasSeoTags(string $url): void
    {
        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame('bg', $crawler->filter('html')->attr('lang'));
        self::assertCount(1, $crawler->filter('h1'));
        self::assertNotEmpty($crawler->filter('title')->text());
        foreach (['meta[name="description"]', 'link[rel="canonical"]', 'meta[property="og:title"]', 'meta[property="og:description"]', 'meta[property="og:url"]', 'meta[property="og:image"]'] as $selector) {
            self::assertNotEmpty($crawler->filter($selector)->attr('content') ?? $crawler->filter($selector)->attr('href'), $selector);
        }
    }

    #[DataProvider('pages')]
    public function testNoEnglishTextOnPublicPages(string $url): void
    {
        $crawler = $this->client->request('GET', $url);

        self::assertSame([], $this->latinWords($crawler), 'English words on '.$url);
    }

    #[DataProvider('pages')]
    public function testCookiesOnPublicPages(string $url): void
    {
        $this->client->request('GET', $url);

        $cookies = $this->client->getResponse()->headers->getCookies();
        if ('/karta-na-denya' === $url) {
            self::assertCount(2, $cookies);
            self::assertSame('/en/card-of-the-day', $cookies[1]->getPath());
            self::assertSame($cookies[0]->getValue(), $cookies[1]->getValue());
            self::assertSame('zanimalnik_tarot', $cookies[0]->getName());
            self::assertSame($url, $cookies[0]->getPath());
            self::assertTrue($cookies[0]->isHttpOnly());
            self::assertSame(strtotime('tomorrow'), $cookies[0]->getExpiresTime());
        } else {
            self::assertSame([], $cookies);
        }
    }

    public function testPagesOfTheFormerSiteLeadToAboutTheSite(): void
    {
        foreach (['/about/', '/contact/'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/za-sajta', 301, $url);
        }
    }

    public function testDraftIsHiddenEverywhere(): void
    {
        $this->client->request('GET', '/kuest/shepotat-na-stalbishteto');
        self::assertResponseStatusCodeSame(404);

        foreach (['/kuesti', '/pateki/slovo', '/'] as $url) {
            $this->client->request('GET', $url);
            self::assertStringNotContainsString('Шепотът на стълбището', (string) $this->client->getResponse()->getContent(), $url);
        }

        $this->client->request('GET', '/sitemap.xml');
        self::assertStringNotContainsString('shepotat-na-stalbishteto', (string) $this->client->getResponse()->getContent());
    }

    public function testPathPageListsQuestsAtACrossroads(): void
    {
        // "Нов път към вкъщи" belongs to Кривите пътеки and also to Взор
        $this->client->request('GET', '/pateki/vzor');
        self::assertSelectorTextContains('.card-grid', 'Нов път към вкъщи');
    }

    public function testCatalogueUsesPublishedSheetsAndKeepsBookNumbersAndLanguage(): void
    {
        $printed = $this->em->getRepository(Quest::class)->findOneBy(['slug' => 'kartata-po-pamet']);
        $printed->setPdfPath('override.pdf')->setPrintDescription('Ново описание');
        foreach (['first', 'second', 'draft', 'future', 'without'] as $slug) {
            $quest = (new Quest())->setTitle('Игра '.$slug)->setSlug($slug)->setPath($printed->getPath())
                ->setDuration('5 минути')->setSummary('Описание '.$slug)->setIsPublished('draft' !== $slug)
                ->setPublishedAt(new \DateTimeImmutable('future' === $slug ? 'tomorrow' : ('first' === $slug ? '-2 days' : 'yesterday')))
                ->setPdfPath('without' === $slug ? null : $slug.'.pdf')->setPrintDescription('   ');
            $this->em->persist($quest);
        }
        $this->em->flush();
        $this->em->getConnection()->insert('english_translations', [
            'id' => hash('sha256', "content\0Ново описание"), 'domain' => 'content',
            'source' => 'Ново описание', 'translation' => 'Revised introduction',
        ]);
        $page = $this->client->request('GET', '/igri-za-razpechatvane');
        self::assertSelectorCount(24, '.print-grid li');
        self::assertSelectorTextContains('.print-cover a[download]', '22 игри');
        self::assertSelectorTextContains('.print-spec', '22 страници');
        self::assertSame(['Описание second', 'Описание first', 'Ново описание'],
            array_slice($page->filter('.print-intro')->extract(['_text']), 0, 3));
        self::assertSelectorExists('#sheet-1 a[download][href="/uploads/quests/pdf/override.pdf"]');
        self::assertSelectorNotExists('#sheet-1 img');
        self::assertSelectorExists('#sheet-second a[href="/kuest/second"]');
        $this->client->request('GET', '/en/printable-games');
        self::assertSelectorTextSame('#sheet-1 .print-intro', 'Revised introduction');
        self::assertSelectorExists('#sheet-1 a[download][href="/worksheets/en/kartata-po-pamet.pdf"]');
        self::assertSelectorExists('#sheet-second a[download][hreflang="bg"]');
        self::assertSelectorTextContains('#sheet-second .translation-pending', 'In Bulgarian');
    }

    public function testPrintableEditionAndLinksInBothLanguages(): void
    {
        $other = ['bg' => '/en/printable-games', 'en' => '/igri-za-razpechatvane'];
        $this->client->request('GET', '/sitemap.xml');
        $sitemap = (string) $this->client->getResponse()->getContent();
        foreach (['bg' => '/igri-za-razpechatvane', 'en' => '/en/printable-games'] as $lang => $url) {
            $english = 'en' === $lang;
            $prefix = $english ? '/en/quest/' : '/kuest/';
            self::assertStringContainsString('http://localhost'.$url.'</loc>', $sitemap);
            $page = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', $english ? 'Printable games' : 'Игри за разпечатване');
            self::assertSelectorExists('link[rel="canonical"][href="http://localhost'.$url.'"]');
            self::assertSelectorExists('link[rel="alternate"][href="http://localhost'.$other[$lang].'"]');
            self::assertSelectorExists('.language-switch[href^="'.$other[$lang].'?choose_language="]');
            self::assertSelectorExists('footer a[href="'.$url.'"]');
            self::assertSelectorExists('main a[href="'.$prefix.'kartata-po-pamet"]');
            self::assertSelectorNotExists('main a[href="'.$prefix.'shepotat-na-stalbishteto"]');
            self::assertSelectorNotExists('main a[href="'.$prefix.'chuzhd-izbor"]'); // absent from the sample database
            self::assertSame('CollectionPage', json_decode($page->filter('script[type="application/ld+json"]')->text(), true)['@graph'][0]['@type']);
            if ($english) {
                self::assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', $page->filter('main')->text());
            }
            $book = '/worksheets/zanimalnik-'.$lang.'.pdf';
            self::assertSelectorExists('main a[download][href="'.$book.'"]');
            self::assertFileExists(__DIR__.'/../../public_html'.$book);
            $files = $page->filter('.print-grid a[download]')->extract(['href']);
            self::assertCount(22, array_unique($files));
            self::assertSame('/worksheets/'.$lang.'/kartata-po-pamet.pdf', $files[0]);
            self::assertSame('/worksheets/'.$lang.'/nov-pat-kam-vkashti.pdf', end($files));
            foreach ($files as $pdf) {
                self::assertStringStartsWith('/worksheets/'.$lang.'/', $pdf);
                $preview = substr($pdf, 0, -4).'.png';
                $thumbnail = dirname($pdf).'/thumb/'.basename($preview);
                self::assertSelectorExists('a[href="'.$preview.'"] img[src="'.$thumbnail.'"]');
                foreach ([$pdf, $preview, $thumbnail] as $file) {
                    self::assertFileExists(__DIR__.'/../../public_html'.$file);
                }
            }
            $this->client->request('GET', $english ? '/en/quests' : '/kuesti');
            self::assertSelectorExists('main a[href="'.$url.'"]');
            $this->client->request('GET', $prefix.'kartata-po-pamet');
            self::assertSelectorExists('.quest-sheet a[href="'.$url.'"]');
        }
    }

    public function testIdeasAreReadableAndEveryChoiceHasThreeSuggestionsInBothLanguages(): void
    {
        $routes = ['bg' => '/kakvo-da-pravya-kogato-mi-e-skuchno', 'en' => '/en/what-to-do-when-bored'];
        foreach ($routes as $lang => $url) {
            $english = 'en' === $lang;
            $page = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('h1', $english ? 'What to do when you’re bored' : 'Какво да правя, когато ми е скучно?');
            self::assertSelectorExists('link[rel="canonical"][href="http://localhost'.$url.'"]');
            self::assertSelectorExists('link[rel="alternate"][href="http://localhost'.$routes[$english ? 'bg' : 'en'].'"]');
            self::assertCount(3, $page->filter('.idea-picker input[checked]'));
            self::assertCount(3, $page->filter('.idea-shelf > .idea-note'));
            self::assertCount(45, array_unique($page->filter('.idea-note h4')->extract(['_text'])));
            self::assertCount(45, array_unique($page->filter('.idea-note p')->extract(['_text'])));
            $text = $page->filter('main')->text();
            self::assertDoesNotMatchRegularExpression('/(?:quick|half|long)\./', $text);
            if ($english) {
                self::assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', $text);
            }

            $keys = $page->filter('.idea-note')->extract(['data-key']);
            foreach (['quick', 'half', 'long'] as $time) {
                foreach (['solo', 'together', 'kids'] as $company) {
                    foreach (['home', 'outside', 'work'] as $place) {
                        $matches = ["$time.$company.$place", "$time.any.$place", "$time.$company.any"];
                        self::assertEqualsCanonicalizing($matches, array_values(array_intersect($keys, $matches)));
                    }
                }
            }

            foreach ([$english ? '/en' : '/', $english ? '/en/quests' : '/kuesti'] as $source) {
                $this->client->request('GET', $source);
                self::assertSelectorExists('main a[href="'.$url.'"]');
            }
        }
    }

    public function testGamesForTwoOfferFiveLocalSheetsAndOnlyPublishedRules(): void
    {
        $path = $this->em->getRepository(Quest::class)->findOneBy(['slug' => 'nov-pat-kam-vkashti'])->getPath();
        $quest = (new Quest())->setTitle('Митница за предмети')->setSlug('mitnitsa-za-predmeti')->setPath($path)->setIsPublished(true);
        $this->em->persist($quest);
        $this->em->flush();

        foreach (['bg' => '/igri-za-dvama', 'en' => '/en/games-for-two'] as $lang => $url) {
            $english = 'en' === $lang;
            $prefix = $english ? '/en/quest/' : '/kuest/';
            $page = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('h1', $english ? 'Games for two' : 'Игри за двама');
            self::assertSelectorExists('link[rel="canonical"][href="http://localhost'.$url.'"]');
            self::assertCount(5, $page->filter('.duo-game'));
            self::assertSelectorExists('#mitnitsa-za-predmeti[open] .duo-secret:not([open])');
            self::assertSelectorExists('.duo-actions a[href="'.$prefix.'mitnitsa-za-predmeti"]');
            self::assertSelectorNotExists('.duo-actions a[href="'.$prefix.'chuzhd-izbor"]');
            $files = $page->filter('.duo-actions a[download]')->extract(['href']);
            self::assertCount(5, array_unique($files));
            foreach ($files as $file) {
                self::assertStringStartsWith('/worksheets/'.$lang.'/', $file);
                self::assertFileExists(__DIR__.'/../../public_html'.$file);
            }
            if ($english) {
                self::assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', $page->filter('main')->text());
            }
            foreach ([$prefix.'mitnitsa-za-predmeti', $english ? '/en/quests' : '/kuesti', $english ? '/en/printable-games' : '/igri-za-razpechatvane'] as $from) {
                $this->client->request('GET', $from);
                self::assertSelectorExists('main a[href="'.$url.'"]');
            }
        }
    }

    public function testQuestPageShowsPdfBlockOnlyWhenThereIsAPdf(): void
    {
        // All the existing quests have sheets now. Simulate a newly published quest.
        $path = $this->em->getRepository(Quest::class)->findOneBy(['slug' => 'nov-pat-kam-vkashti'])->getPath();
        $quest = (new Quest())->setTitle('Нов куест')->setSlug('nov-kuest')->setPath($path)->setIsPublished(true);
        $this->em->persist($quest);
        $this->em->flush();

        $this->client->request('GET', '/kuest/mnogolikata-duma');
        self::assertSelectorTextContains('a[download]', 'Изтегли листа на куеста');
        self::assertSelectorExists('details.pdf-preview img[src="/worksheets/bg/mnogolikata-duma.png"]');

        $this->client->request('GET', '/kuest/nov-kuest');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[download]');

        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $em->getRepository(Quest::class)->findOneBy(['slug' => 'nov-kuest'])->setPdfPath('original.pdf');
        $em->flush();
        $this->client->request('GET', '/en/quest/nov-kuest');
        self::assertSelectorExists('a[download][hreflang="bg"][href="/uploads/quests/pdf/original.pdf"]');
        self::assertSelectorTextContains('.quest-sheet .translation-pending', 'In Bulgarian');
    }

    public function testWorksheetMatchesLanguageAndKeepsUploadedAlternatives(): void
    {
        $slugs = [
            'kartata-po-pamet', 'tri-prognozi-za-denya', 'mitnitsa-za-predmeti',
            'mnogolikata-duma', 'sedem-zhalti-neshta', 'kolko-minuti-do',
            'akustichna-kartografia', 'chuzhdo-zanimanie', 'razkaz-v-chuzhdi-asotsiatsii',
            'predi-praga', 'den-na-lyavata-raka', 'gradat-igrae-vav-film-ti-si-rezhisyora',
            'tipologia-na-chakaneto', 'pozhelanie-bez-klisheta', 'kadar-pod-prikritie',
            'chuzhd-izbor', 'nevidimiyat-poluchatel',
            'kotva-i-skitnik', 'zvuk-bez-ime', 'razgovor-bez-chernova',
            'nekazanoto', 'nov-pat-kam-vkashti',
        ];
        // Only some of the published quests are in the example database.
        $quests = $this->em->getRepository(Quest::class);
        $path = $quests->findOneBy(['slug' => 'nov-pat-kam-vkashti'])->getPath();
        foreach ($slugs as $slug) {
            if (!$quests->findOneBy(['slug' => $slug])) {
                $this->em->persist((new Quest())->setTitle($slug)->setSlug($slug)->setPath($path)->setIsPublished(true));
            }
        }
        $this->em->flush();
        foreach (['/kuest/' => 'bg', '/en/quest/' => 'en'] as $prefix => $locale) {
            foreach ($slugs as $slug) {
                $this->client->request('GET', $prefix.$slug);
                self::assertSelectorExists('a[download][hreflang="'.$locale.'"][href="/worksheets/'.$locale.'/'.$slug.'.pdf"]');
                self::assertSelectorExists('details.pdf-preview img[src="/worksheets/'.$locale.'/'.$slug.'.png"]');
                self::assertSelectorNotExists('.quest-sheet .translation-pending');
            }
        }
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $em->getRepository(Quest::class)->findOneBy(['slug' => 'mnogolikata-duma'])->setPdfPath('my copy.pdf');
        $em->flush();
        $this->client->request('GET', '/kuest/mnogolikata-duma');
        self::assertSelectorExists('a[download][href="/uploads/quests/pdf/my%20copy.pdf"]');
        self::assertSelectorExists('details.pdf-preview object');
        $this->client->request('GET', '/en/quest/mnogolikata-duma');
        self::assertSelectorExists('a[download][hreflang="en"][href="/worksheets/en/mnogolikata-duma.pdf"]');
    }

    public function testQuestPageLeadsOnToRelatedQuests(): void
    {
        $crawler = $this->client->request('GET', '/kuest/sedem-zhalti-neshta');

        $titles = $crawler->filter('.quest-next a.btn')->each(fn (Crawler $n) => trim($n->text()));
        self::assertCount(3, $titles);
        self::assertSelectorNotExists('.quest-next .quest-card', 'Plain buttons with the titles, not cards.');
        self::assertNotContains('Седем жълти неща', $titles, 'The quest does not suggest itself.');
        self::assertNotContains('Шепотът на стълбището', $titles, 'Drafts are never suggested.');
        // the first two share the path "Взор" with it, the rest only tags
        self::assertEqualsCanonicalizing(['Картата по памет', 'Нов път към вкъщи'], \array_slice($titles, 0, 2));
    }

    public function testQuestPageHasAShareButtonWithItsOwnAddress(): void
    {
        $crawler = $this->client->request('GET', '/kuest/nekazanoto');

        $share = $crawler->filter('[data-controller="share"]');
        self::assertSame('http://localhost/kuest/nekazanoto', $share->attr('data-share-url-value'));
        self::assertNotNull($share->attr('hidden'), 'Without JavaScript the button would do nothing, so it starts hidden.');
        self::assertSelectorTextContains('[data-controller="share"] button', 'Сподели куеста');
    }

    public function testQuestCardsShowTheirTags(): void
    {
        $crawler = $this->client->request('GET', '/kuesti');

        $card = $crawler->filter('.quest-card')->reduce(fn (Crawler $n) => str_contains($n->text(), 'Нов път към вкъщи'));
        self::assertEqualsCanonicalizing(
            ['#навън', '#без телефон', '#сам'],
            $card->filter('.quest-card-tags > span:not(.sr-only)')->each(fn (Crawler $n) => trim($n->text())),
        );
        self::assertCount(0, $card->filter('.quest-card-tags a'), 'The card is one link; tags inside it are labels.');

        // filtering by one tag still shows every tag of the quests that match
        $crawler = $this->client->request('GET', '/kuesti?tag=bez-telefon');
        self::assertCount(3, $crawler->filter('.quest-card-tags > span:not(.sr-only)'));
    }

    public function testFilterWorksWithoutJavaScript(): void
    {
        $crawler = $this->client->request('GET', '/kuesti?pateka=orakul&trudnost=2');

        $titles = $crawler->filter('.quest-card-title')->each(fn (Crawler $n) => trim($n->text()));
        self::assertSame(['Три прогнози за деня'], $titles);
        self::assertSelectorTextContains('.results-count', '1 куест');
    }

    public function testHomePlacesErrandFirstAndJournalLast(): void
    {
        $page = $this->client->request('GET', '/');
        $sections = $page->filter('main > section[aria-labelledby]')->each(fn (Crawler $s) => $s->attr('aria-labelledby'));
        self::assertSame(['errand-title', 'tarot-title', 'paths-title', 'sign-title', 'daily-title', 'journal-title'], $sections);
        self::assertSelectorNotExists('#latest-title');
        self::assertSelectorExists('#today-card[src="/karta-na-denya"]');
        self::assertSelectorTextContains('a[href="/karta-na-denya/vapros"]', 'Задай личен въпрос');
    }

    public function testHomeShowsOneDailyChallengePerPath(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertSelectorTextContains('#daily-title', 'Предизвикателства на деня');
        self::assertCount(4, $crawler->filter('#daily-title')->closest('section')->filter('.quest-card'));
    }

    public function testOnlyOpeningTheJokePageChoosesTodaysJoke(): void
    {
        $home = $this->client->request('GET', '/');
        self::assertSelectorNotExists('main .joke-note');
        self::assertSelectorNotExists('#site-nav a[href="/shega-na-denya"]');
        self::assertSelectorNotExists('.site-footer a[href="/shegi"]');
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM jokes WHERE last_shown_on IS NOT NULL'));
        $link = $home->filter('.site-footer a[href="/shega-na-denya"]');
        self::assertSame('Шега на деня', $link->text());

        $page = $this->client->click($link->link());
        self::assertMatchesRegularExpression('/^(Шега|Виц|Меме) на деня$/u', $page->filter('h1#joke-title')->text());
        $text = $page->filter('.joke-text')->text();
        self::assertNotSame('', $text);
        $url = $page->filter('.joke-caption [data-share-url-value]')->attr('data-share-url-value');
        self::assertSame('http://localhost/shegi#'.$page->filter('figure')->attr('id'), $url);
        $archive = $this->client->click($page->filter('.account-tabs a[href="/shegi"]')->link());
        self::assertSame($text, $archive->filter('#'.parse_url($url, PHP_URL_FRAGMENT).' .joke-text')->text());
        self::assertSame($text, $this->client->request('GET', '/shega-na-denya')->filter('.joke-text')->text());
    }

    public function testArchiveListsOnlyActiveJokesNewestFirstWithoutChoosingTodaysJoke(): void
    {
        $hidden = (new Joke())->setText('Скрита шега')->setIsActive(false);
        $latest = (new Joke())->setText("Първи ред\nВтори ред <script>лоша шега</script>");
        $this->em->persist($hidden);
        $this->em->persist($latest);
        $this->em->flush();
        $archive = $this->client->request('GET', '/shegi');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.account-tabs a[aria-current="page"][href="/shegi"]');
        self::assertSelectorExists('.account-tabs a[href="/shega-na-denya"]');
        self::assertStringNotContainsString('Скрита шега', $archive->html());
        self::assertSelectorNotExists('.joke-text script');
        self::assertSelectorExists('.joke-text br');
        self::assertSelectorTextContains('.joke-text', '<script>лоша шега</script>');
        $notes = $archive->filter('figure.joke-note');
        self::assertSame('shega-'.$latest->getId(), $notes->first()->attr('id'));
        $ids = $this->em->getConnection()->fetchFirstColumn('SELECT id FROM jokes WHERE is_active = 1 ORDER BY created_at DESC, id DESC');
        self::assertSame(array_map(fn ($id) => 'shega-'.$id, $ids), $notes->extract(['id']));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM jokes WHERE last_shown_on IS NOT NULL'));
    }

    public function testJokePageWorksWithoutActiveJokes(): void
    {
        $this->em->createQuery('DELETE FROM App\Entity\Joke')->execute();
        $this->client->request('GET', '/shega-na-denya');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Шега на деня');
        self::assertSelectorTextContains('main', 'Днес сме сериозни. Засега.');
        self::assertSelectorNotExists('.joke-image');
        $this->client->request('GET', '/shegi');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Засега тук цари подозрителна сериозност.');
        self::assertSelectorNotExists('figure.joke-note');
    }

    public function testSitemapAndRobots(): void
    {
        $this->client->request('GET', '/sitemap.xml');
        self::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string((string) $this->client->getResponse()->getContent());
        $locs = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
        self::assertContains('http://localhost/shega-na-denya', $locs);
        self::assertContains('http://localhost/shegi', $locs);
        self::assertContains('http://localhost/virtualna-vrachka', $locs);
        self::assertContains('http://localhost/blog', $locs);
        self::assertNotContains('http://localhost/karta-na-denya/vapros', $locs);
        self::assertCount(2 * (11 + 4 + 8 + 1 + 2 + 1), $locs, 'home, quests, printables, games for two, ideas, about, tarot, guide, blog, joke, archive + 4 paths + 8 published quests + the wall of comments + the bureau of certificates and its register + the errand');
        self::assertContains('http://localhost/kuest/mnogolikata-duma', $locs);

        $this->client->request('GET', '/robots.txt');
        self::assertStringContainsString('Disallow: /admin', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Sitemap: http://localhost/sitemap.xml', (string) $this->client->getResponse()->getContent());
    }

    public function testNotFoundPageIsInTheSiteStyle(): void
    {
        // the styled error page is what visitors get in production (debug off)
        self::ensureKernelShutdown();
        $client = static::createClient(['debug' => false]);

        $crawler = $client->request('GET', '/nyama-takava-stranitsa');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Тази пътека не води наникъде');
        self::assertSelectorExists('a[href="/kuesti"]');
        self::assertSame([], $this->latinWords($crawler));
        // a page that does not exist has no address of its own and stays out of search engines
        self::assertSelectorNotExists('link[rel="canonical"]');
        self::assertSelectorNotExists('meta[property="og:url"]');
        self::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    public function testSharedLinksHaveAPicture(): void
    {
        // pages without a picture of their own get the card of the site
        $crawler = $this->client->request('GET', '/');
        self::assertMatchesRegularExpression('~^http://localhost/assets/images/share[-.\w]*\.jpg$~', $crawler->filter('meta[property="og:image"]')->attr('content'));
        self::assertCount(1, $crawler->filter('meta[property="og:image"]'));
        self::assertSame('1200', $crawler->filter('meta[property="og:image:width"]')->attr('content'));

        self::assertFileExists(static::getContainer()->getParameter('kernel.project_dir').'/public_html/favicon.ico');
    }

    public function testHomeInvitesVisitorsToKeepAJournal(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertSelectorTextSame('#journal-title', 'Личен дневник');
        $section = $crawler->filter('#journal-title')->closest('section');
        self::assertStringContainsString('Дневникът е само твой', $section->text());
        self::assertCount(1, $section->filter('a[href="/registratsiya"]'));
        self::assertCount(1, $section->filter('a[href="/vhod"]'));

        $this->client->loginUser($this->createUser('mila@example.com', ['ROLE_USER']));
        $section = $this->client->request('GET', '/')->filter('#journal-title')->closest('section');
        self::assertCount(1, $section->filter('a[href="/dnevnik"]'));
        self::assertCount(0, $section->filter('a[href="/registratsiya"]'));
    }

    public function testTheMenuHasOneLinkForTheQuestsAndAboutIsOnlyInTheFooter(): void
    {
        $crawler = $this->client->request('GET', '/pateki/vzor');

        self::assertSame('Куестове', $crawler->filter('#site-nav a[href="/kuesti"]')->text());
        self::assertSame('page', $crawler->filter('#site-nav a[href="/kuesti"]')->attr('aria-current'));
        self::assertCount(0, $crawler->filter('#site-nav a[href^="/pateki/"]'));
        self::assertSame(['Куестове', 'Таро', 'Заръка', 'Бюро', 'Дневник'], $crawler->filter('#site-nav a')->each(fn ($a) => $a->text()));
        self::assertSelectorCount(5, '#site-nav svg[aria-hidden="true"]');
        self::assertSelectorExists('.site-account[href="/vhod"]');
        self::assertSame('/vhod?kam=/dnevnik', $crawler->filter('#site-nav a')->last()->attr('href'));

        self::assertCount(0, $crawler->filter('#site-nav a[href="/za-sajta"]'));
        self::assertCount(1, $crawler->filter('.site-footer a[href="/za-sajta"]'));
    }

    public function testThePathsAreButtonsAboveTheFiltersOfTheQuests(): void
    {
        $crawler = $this->client->request('GET', '/kuesti?pateka=orakul&trudnost=2');

        // every path and "all", each a link that keeps the other filters
        $picks = $crawler->filter('.path-picks a');
        self::assertSame(['Всички', 'Взор', 'Слово', 'Оракул', 'Кривите пътеки'], $picks->each(static fn (Crawler $pick) => trim($pick->text())));
        self::assertSame('/kuesti?trudnost=2', $picks->first()->attr('href'));
        self::assertSame('/kuesti?pateka=vzor&trudnost=2', $picks->eq(1)->attr('href'));
        self::assertSame(['Оракул'], $crawler->filter('.path-picks a[aria-current="true"]')->each(static fn (Crawler $pick) => trim($pick->text())));

        // the filters are only the difficulty and the tag; the chosen path travels with the form
        self::assertSame(['trudnost', 'tag'], $crawler->filter('.filters select')->each(static fn (Crawler $select) => $select->attr('name')));
        self::assertSame('orakul', $crawler->filter('.filters input[type="hidden"][name="pateka"]')->attr('value'));
    }

    public function testEnglishDetectorActuallyCatchesEnglish(): void
    {
        // control: proves the check above is not silently passing
        $crawler = new Crawler('<html><head><meta name="description" content="Quests"></head><body>Здравей <b>world</b> <img alt="Cover" src="x"> <button aria-label="Close"></button> PDF zanimalnik.com<script>var english = 1</script></body></html>');

        self::assertEqualsCanonicalizing(['world', 'Cover', 'Close', 'Quests'], $this->latinWords($crawler));
    }

    /** Visible text, titles and accessibility texts that contain Latin words. */
    private function latinWords(Crawler $crawler): array
    {
        $crawler = $crawler->filter('html');
        $node = $crawler->getNode(0)->cloneNode(true);
        foreach (['script', 'style', 'svg', 'noscript'] as $tag) {
            foreach (iterator_to_array($node->getElementsByTagName($tag)) as $el) {
                $el->parentNode->removeChild($el);
            }
        }
        $texts = [$node->textContent];
        foreach ((new Crawler($node))->filter('[alt], [title], [aria-label], [placeholder], meta[name="description"], meta[property^="og:title"], meta[property^="og:description"]') as $el) {
            foreach (['alt', 'title', 'aria-label', 'placeholder', 'content'] as $attr) {
                if ($el->hasAttribute($attr) && 'content' !== $attr || ($el->nodeName === 'meta' && 'content' === $attr)) {
                    $texts[] = $el->getAttribute($attr);
                }
            }
        }

        preg_match_all('/\b[A-Za-z]{2,}\b/', implode(' ', $texts), $m);

        return array_values(array_unique(array_diff($m[0], self::ALLOWED_LATIN)));
    }
}
