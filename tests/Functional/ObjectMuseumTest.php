<?php

namespace App\Tests\Functional;

use App\Tests\Support\WebDatabaseTestCase;

final class ObjectMuseumTest extends WebDatabaseTestCase
{
    public function testTheMuseumIsReachableFromTheHomePageWithoutAnAccount(): void
    {
        $this->loadFixtures();
        $home = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $this->client->click($home->selectLink('Направи табелка')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Музей за един предмет');
        self::assertSelectorTextSame('.museum-label h3', 'Лъжицата с кривата дръжка');
        self::assertSelectorTextContains('noscript', 'Можеш и да препишеш примера');
        self::assertSelectorNotExists('.museum-editor form');
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));
    }

    public function testTheMuseumHasAReadOnlyPublicAddress(): void
    {
        $this->client->request('POST', '/muzej', ['name' => 'Предмет']);
        self::assertResponseStatusCodeSame(405);

        $this->client->request('GET', '/sitemap.xml');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('http://localhost/muzej</loc>', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/llms.txt');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('[Музей за един предмет](http://localhost/muzej)', $this->client->getResponse()->getContent());
    }
}
