<?php

namespace App\Tests\Functional;

use App\Entity\Quest;
use App\Entity\User;
use App\Entity\Wall;
use App\Tests\Support\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Component\DomCrawler\Crawler;

final class SearchTest extends WebDatabaseTestCase
{
    private const JSON = 'script[type="application/ld+json"]';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadFixtures();
    }

    private function graph(Crawler $page): array
    {
        self::assertCount(1, $page->filter(self::JSON));
        $data = json_decode($page->filter(self::JSON)->getNode(0)->textContent, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('https://schema.org', $data['@context']);

        return $data['@graph'];
    }

    public function testSitemapUrlsDescribeOnlyTheirOwnPublicPage(): void
    {
        $this->client->request('GET', '/sitemap.xml');
        $xml = simplexml_load_string((string) $this->client->getResponse()->getContent());
        $urls = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
        self::assertSame($urls, array_unique($urls));
        foreach ($urls as $url) {
            $page = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertSelectorNotExists('meta[name=robots][content*=noindex]');
            self::assertSame($url, $page->filter('link[rel=canonical]')->attr('href'));
            $nodes = $this->graph($page);
            $node = array_pop($nodes);
            self::assertSame($url, $node['url']);
            self::assertSame($page->filter('title')->text(), $node['name']);
            self::assertSame($page->filter('meta[name=description]')->attr('content'), $node['description']);
            $english = str_starts_with($url, 'http://localhost/en');
            $home = $english ? 'http://localhost/en' : 'http://localhost/';
            self::assertSame($english ? 'en' : 'bg', $node['inLanguage']);
            self::assertSame($url, $page->filter('link[hreflang="'.$node['inLanguage'].'"]')->attr('href'));
            self::assertSame($home.'#website', $node['isPartOf']['@id']);
            if ($home === $url) {
                self::assertSame('WebSite', $nodes[0]['@type']);
                self::assertSame($english ? 'Zanimalnik' : 'Занималник', $nodes[0]['name']);
                self::assertContains('zanimalnik.com', $nodes[0]['alternateName']);
                self::assertSame($url, $nodes[0]['url']);
                continue;
            }

            self::assertSame('BreadcrumbList', $node['breadcrumb']['@type']);
            $trail = $node['breadcrumb']['itemListElement'];
            self::assertSame(range(1, count($trail)), array_column($trail, 'position'));
            self::assertSame($home, $trail[0]['item']);
            self::assertSame($url, end($trail)['item']);
            foreach ($trail as $crumb) {
                self::assertNotEmpty($crumb['name']);
                self::assertContains($crumb['item'], $urls);
            }
        }
    }

    public function testQuestSearchTitlesAreLocalisedAndSeparateFromTheHeading(): void
    {
        foreach ([
            '/kuest/mnogolikata-duma' => ['Многоликата дума', 'Игра с многозначни думи – Многоликата дума · Занималник'],
            '/en/quest/mnogolikata-duma' => ['A word of many faces', 'A Word of Many Faces – Play with Double Meanings · Zanimalnik'],
        ] as $url => [$heading, $title]) {
            $page = $this->client->request('GET', $url);
            self::assertSelectorTextSame('h1', $heading);
            self::assertSelectorTextSame('title', $title);
            self::assertSame($title, $page->filter('meta[property="og:title"]')->attr('content'));
            self::assertSame($title, $this->graph($page)[0]['name']);
        }
    }

    public function testEnglishSearchTitleCanBeEditedWithoutChangingTheQuestName(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', [User::ROLE_ADMIN]));
        $page = $this->client->request('GET', '/admin/translations?group=quest_titles&q='.urlencode('Игра с многозначни думи'));
        $this->client->submit($page->filter('form[id^="t-"] button')->form(), ['english' => 'A Game of Words & Meanings']);
        self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/en/quest/mnogolikata-duma');
        self::assertSelectorTextSame('h1', 'A word of many faces');
        self::assertSelectorTextSame('title', 'A Game of Words & Meanings · Zanimalnik');
        $this->client->request('GET', '/kuest/mnogolikata-duma');
        self::assertSelectorTextSame('title', 'Игра с многозначни думи – Многоликата дума · Занималник');
    }

    public function testUnlistedQuestUsesItsTranslatedNameForSearch(): void
    {
        $quest = $this->em->getRepository(Quest::class)->findOneBy(['slug' => 'mnogolikata-duma']);
        $quest->setTitle('Нов куест');
        $this->em->flush();
        $this->em->getConnection()->insert('english_translations', [
            'id' => hash('sha256', "content\0Нов куест"), 'domain' => 'content',
            'source' => 'Нов куест', 'translation' => 'New quest',
        ]);
        $this->client->request('GET', '/en/quest/mnogolikata-duma');
        self::assertSelectorTextSame('title', 'New quest · Zanimalnik');
    }

    public function testOracleIntroIsPublicAndDoesNotUseTheQuestionAllowance(): void
    {
        $home = $this->client->request('GET', '/');
        self::assertSame('/virtualna-vrachka', $home->selectLink('Как работи врачката?')->attr('href'));
        self::assertSame('/karta-na-denya/vapros', $home->filter('.tarot-invite .btn')->attr('href'));
        $this->client->request('GET', '/karta-na-denya');
        self::assertSelectorExists('main a[href="/virtualna-vrachka"]');
        $db = $this->em->getConnection();
        $requests = (int) $db->fetchOne('SELECT SUM(requests) FROM tarot_usage');
        $guide = $this->client->request('GET', '/virtualna-vrachka');
        self::assertSelectorNotExists('main form');
        self::assertSelectorTextContains('.oracle-example', 'Примерно тълкуване');
        self::assertSelectorExists('main a[href="/karta-na-denya/vapros"]');
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        self::assertSame($requests, (int) $db->fetchOne('SELECT SUM(requests) FROM tarot_usage'));
        $this->client->request('GET', '/karta-na-denya/vapros');
        foreach (['talkuvane', 'ti-ili-vrachkata'] as $section) {
            self::assertSelectorExists('.oracle-examples a[href="/virtualna-vrachka#'.$section.'"][target="_blank"]');
            self::assertCount(1, $guide->filter('section#'.$section));
        }
        self::assertSelectorExists('meta[name=robots][content=noindex]');
        self::assertSelectorNotExists(self::JSON);
        $this->client->request('GET', '/u/999999');
        self::assertSelectorExists('meta[name=robots][content=noindex]');
        self::assertSelectorNotExists(self::JSON);
    }

    #[WithEnvironmentVariable('BLOG_ENABLED', '1')]
    public function testEditorTextIsEscapedExactlyOnceInHtmlAndCannotCloseJsonScript(): void
    {
        $title = 'Слънце & луна "</script><em id="boom">"';
        $wall = (new Wall('luna', $title, new \DateTimeImmutable('2026-12-10 14:50:00')))->setBody('<p>Въпрос &amp; отговор</p>');
        $this->em->persist($wall);
        $quest = $this->em->getRepository(Quest::class)->findOneBy(['slug' => 'mnogolikata-duma']);
        $quest->setTitle($title)->setSummary('Две думи & един въпрос');
        $this->em->flush();
        $post = $this->client->request('GET', '/blog/2026/12/10/luna/');
        $page = $this->graph($post)[0];
        self::assertSame('BlogPosting', $page['mainEntity']['@type']);
        self::assertSame($title, $page['mainEntity']['headline']);
        self::assertSame('Въпрос & отговор', $page['description']);
        self::assertSelectorNotExists('#boom');
        $questPage = $this->client->request('GET', '/kuest/'.$quest->getSlug());
        $page = $this->graph($questPage)[0];
        self::assertSame($title.' · Занималник', $page['name']);
        self::assertSame($page['name'], $questPage->filter('title')->text());
        self::assertSame('Две думи & един въпрос', $page['description']);
        self::assertSelectorNotExists('#boom');
    }
}
