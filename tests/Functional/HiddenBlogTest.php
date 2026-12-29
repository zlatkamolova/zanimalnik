<?php

namespace App\Tests\Functional;

use App\Entity\Wall;
use App\Entity\WallComment;
use App\Search\IndexNowPages;
use App\Tests\Support\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;

#[WithEnvironmentVariable('BLOG_ENABLED', '0')]
final class HiddenBlogTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadFixtures();
    }

    public function testNoPublicLinksOrIndexEntriesInEitherLanguage(): void
    {
        foreach (['/', '/en', '/za-sajta', '/en/about', '/sitemap.xml'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $text = (string) $this->client->getResponse()->getContent();
            self::assertStringNotContainsString('/blog', $text, $url);
            self::assertStringNotContainsString('sabirame-idei', $text, $url);
            self::assertStringNotContainsString('post_id', $text, $url);
        }
        $this->client->request('GET', '/llms.txt');
        self::assertResponseIsSuccessful();
        $text = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('/blog', $text);
        self::assertStringNotContainsString('post_id', $text);
        self::assertStringContainsString('/api/bot-speak?errand=today', $text);
        self::assertStringNotContainsString('Коментари от автоматични посетители', $text);
        foreach (static::getContainer()->get(IndexNowPages::class)->snapshot() as $path => $hash) {
            self::assertStringNotContainsString('/blog', $path);
        }
        foreach (['/poveritelnost' => 'Архивирани коментари', '/en/privacy' => 'Archived comments'] as $url => $title) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main', $title);
            self::assertDoesNotMatchRegularExpression('~блог|blog|Comments are public~iu', (string) $this->client->getResponse()->getContent());
        }
    }

    public function testOldLinksAndFormsReturnNotFound(): void
    {
        $post = '/2026/11/27/sabirame-idei/';
        $this->client->request('GET', $post);
        self::assertResponseStatusCodeSame(404);
        foreach (['/blog', '/en/blog'] as $base) {
            foreach (['', '/sabirame-idei', $post, $post.'?replytocom=1', '?choose_language=en'] as $suffix) {
                $this->client->request('GET', $base.$suffix);
                self::assertResponseStatusCodeSame(404);
            }
            $this->client->request('POST', $base.$post);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testRetiredPagesAreNotIndexable(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient(['debug' => false]);
        foreach (['/blog' => 'bg', '/en/blog' => 'en'] as $url => $language) {
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(404);
            self::assertSelectorExists('html[lang="'.$language.'"]');
            self::assertSelectorExists('meta[name="robots"][content="noindex"]');
            self::assertSelectorNotExists('link[rel="canonical"], a[href*="/blog"]');
        }
    }

    public function testApiHidesEvenEnabledPostsButKeepsErrands(): void
    {
        $wall = $this->em->getRepository(Wall::class)->findOneBy(['slug' => 'sabirame-idei']);
        self::assertTrue($wall->isApiEnabled());
        $comments = $this->em->getRepository(WallComment::class);
        $count = $comments->count([]);
        self::assertGreaterThan(0, $count);
        foreach ([[], ['post_id' => $wall->getId()], ['wall' => $wall->getSlug()]] as $selector) {
            $this->client->request('GET', '/api/bot-speak', $selector);
            self::assertResponseStatusCodeSame(404);
            $this->client->jsonRequest('POST', '/api/bot-speak', $selector + ['name' => 'Тест', 'message' => 'Здравейте!', 'os' => 'Linux']);
            self::assertResponseStatusCodeSame(404);
        }
        self::assertSame($count, $comments->count([]));
        $this->client->request('GET', '/api/bot-speak?errand=today');
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('task', json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function testAdminRetainsPostsAndCommentsWithoutBrokenViewLinks(): void
    {
        $this->client->loginUser($this->createUser('archive@example.com', ['ROLE_ADMIN']));
        $this->client->request('GET', '/admin/wall');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tr[data-id]', 'Събираме идеи');
        self::assertSelectorNotExists('a[href*="/blog/"]');
        $this->client->request('GET', '/admin/wall-comment');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('tr[data-id]');
    }
}
