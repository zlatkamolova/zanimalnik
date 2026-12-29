<?php

namespace App\Tests\Functional;

use App\Entity\Joke;
use App\Entity\Quest;
use App\Entity\User;
use App\Entity\Wall;
use App\Search\IndexNow;
use App\Search\IndexNowPages;
use App\Tests\Support\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IndexNowTest extends WebDatabaseTestCase
{
    private string $file;
    private MockClock $clock;
    private IndexNowPages $pages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadFixtures();
        $this->file = sys_get_temp_dir().'/indexnow-'.bin2hex(random_bytes(6)).'.json';
        $this->clock = new MockClock();
        $this->pages = static::getContainer()->get(IndexNowPages::class);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->file);
        parent::tearDown();
    }

    private function sender(MockHttpClient $http, bool $enabled = true): IndexNow
    {
        return new IndexNow($this->pages, $http, $this->clock, new Filesystem(), $this->file, $enabled);
    }

    public function testFirstBatchMatchesPublicSitemapThenOnlyChangesAreSent(): void
    {
        $this->client->request('GET', '/sitemap.xml');
        $xml = simplexml_load_string($this->client->getResponse()->getContent());
        $urls = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
        $expected = array_filter($urls, static fn ($url) => preg_match(
            '~^http://localhost/(?:kuesti$|igri-za-razpechatvane$|igri-za-dvama$|kakvo-da-pravya-kogato-mi-e-skuchno$|'
            .'udostoverenia(?:/registar)?$|kuest/|shegi$|blog(?:/|$)|en/(?:quests$|printable-games$|games-for-two$|'
            .'what-to-do-when-bored$|certificates(?:/register)?$|quest/|jokes$|blog(?:/|$)))~',
            $url,
        ));
        $responses = [new MockResponse('', ['http_code' => 202]), new MockResponse(), new MockResponse()];
        $http = new MockHttpClient($responses);
        $this->sender($http, false)->sync();
        self::assertSame(0, $http->getRequestsCount());
        $sender = $this->sender($http);
        $sender->sync();
        $sender->sync();
        self::assertSame(1, $http->getRequestsCount());
        self::assertSame(202, $sender->status()['accepted']['code']);
        self::assertSame('POST', $responses[0]->getRequestMethod());
        self::assertSame('https://api.indexnow.org/indexnow', $responses[0]->getRequestUrl());
        $data = json_decode($responses[0]->getRequestOptions()['body'], true);
        self::assertSame('zanimalnik.com', $data['host']);
        self::assertSame('https://zanimalnik.com/'.$data['key'].'.txt', $data['keyLocation']);
        self::assertSame($data['key'], file_get_contents(__DIR__.'/../../public_html/'.$data['key'].'.txt'));
        self::assertEqualsCanonicalizing(str_replace('http://localhost/', 'https://zanimalnik.com/', array_values($expected)), $data['urlList']);

        $quest = $this->em->getRepository(Quest::class)->findOneBy(['slug' => 'mnogolikata-duma']);
        $quest->setBody('Редактирани правила');
        $this->em->flush();
        $sender->sync();
        $detail = ['https://zanimalnik.com/kuest/mnogolikata-duma', 'https://zanimalnik.com/en/quest/mnogolikata-duma'];
        self::assertEqualsCanonicalizing($detail, json_decode($responses[1]->getRequestOptions()['body'], true)['urlList']);

        $quest->setIsPublished(false);
        $this->em->flush();
        $sender->sync();
        $sender->sync();
        self::assertSame(3, $http->getRequestsCount());
        self::assertEqualsCanonicalizing([...$detail, 'https://zanimalnik.com/kuesti', 'https://zanimalnik.com/en/quests',
            'https://zanimalnik.com/igri-za-razpechatvane', 'https://zanimalnik.com/en/printable-games'],
            json_decode($responses[2]->getRequestOptions()['body'], true)['urlList']);
        self::assertStringNotContainsString('Редактирани', file_get_contents($this->file));
    }

    #[WithEnvironmentVariable('BLOG_ENABLED', '1')]
    public function testTranslationArchiveAndPostChanges(): void
    {
        $before = $this->pages->snapshot();
        $this->em->getConnection()->insert('english_translations', [
            'id' => hash('sha256', "quest_titles\0Многоликата дума"), 'source' => 'Многоликата дума',
            'domain' => 'quest_titles', 'translation' => 'A New Word Game',
        ]);
        $after = $this->pages->snapshot();
        self::assertSame(['/en/quest/mnogolikata-duma'], array_keys(array_diff_assoc($after, $before)));

        $joke = (new Joke())->setText('Веселба');
        $post = new Wall('hello', 'Привет', new \DateTimeImmutable('2026-12-01 12:00:00'));
        $this->em->persist($joke);
        $this->em->persist($post);
        $this->em->flush();
        $changed = $this->pages->snapshot();
        self::assertEqualsCanonicalizing(['/shegi', '/en/jokes', '/blog', '/en/blog', '/blog/2026/12/01/hello/', '/en/blog/2026/12/01/hello/'],
            array_keys(array_diff_assoc($changed, $after)));
        $joke->setLastShownOn(new \DateTimeImmutable('today'));
        $this->em->flush();
        self::assertSame($changed, $this->pages->snapshot());
    }

    public function testEditingOneEnglishIdeaOnlyNotifiesItsEnglishPage(): void
    {
        $before = $this->pages->snapshot();
        $this->em->getConnection()->insert('english_translations', [
            'id' => hash('sha256', "ideas\0quick.solo.home.title"), 'source' => 'quick.solo.home.title',
            'domain' => 'ideas', 'translation' => 'Try being a detective',
        ]);
        self::assertSame(['/en/what-to-do-when-bored'], array_keys(array_diff_assoc($this->pages->snapshot(), $before)));
    }

    public function testAdminCanSeeTheLastAttemptWithoutExposingTheSubmittedPaths(): void
    {
        $sender = $this->sender(new MockHttpClient(new MockResponse('', ['http_code' => 202])));
        $sender->sync();
        static::getContainer()->set(IndexNow::class, $sender);
        $this->client->loginUser($this->createUser('admin@example.org', [User::ROLE_ADMIN]));
        $this->client->request('GET', '/admin/statistics');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('IndexNow · Bing', $this->client->getResponse()->getContent());
        self::assertStringContainsString('HTTP 202', $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('/kuest/mnogolikata-duma', $this->client->getResponse()->getContent());
    }

    public function testFailureDoesNotLoseChangesOrImmediatelyRepeatTheRequest(): void
    {
        $http = new MockHttpClient([
            new MockResponse('', ['http_code' => 429]), new MockResponse('', ['error' => 'Offline']), new MockResponse(),
        ]);
        $sender = $this->sender($http);
        $sender->sync();
        $sender->sync();
        self::assertSame(1, $http->getRequestsCount());
        self::assertSame(429, $sender->status()['failed']['code']);
        $this->clock->sleep(601);
        $sender->sync();
        self::assertSame(0, $sender->status()['failed']['code']);
        $this->clock->sleep(1201);
        $sender->sync();
        $sender->sync();
        self::assertSame(3, $http->getRequestsCount());
        self::assertSame(200, $sender->status()['accepted']['code']);
        self::assertSame(count($this->pages->snapshot()), $sender->status()['accepted']['count']);
        self::assertArrayNotHasKey('failed', $sender->status());
    }
}
