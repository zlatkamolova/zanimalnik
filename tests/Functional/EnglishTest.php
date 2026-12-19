<?php

namespace App\Tests\Functional;

use App\Entity\Joke;
use App\Entity\User;
use App\Tarot\Oracle;
use App\Tests\Support\WebDatabaseTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\TranslatorBagInterface;

final class EnglishTest extends WebDatabaseTestCase
{
    public function testLanguageSwitchAndLiveComponents(): void
    {
        $this->loadFixtures();
        $page = $this->client->request('GET', '/kuest/mnogolikata-duma');
        self::assertSame('/en/quest/mnogolikata-duma?choose_language=en', $page->filter('.language-switch')->attr('href'));
        $this->client->click($page->filter('.language-switch')->link());
        self::assertResponseRedirects('/en/quest/mnogolikata-duma', 303);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'A word of many faces');
        self::assertSelectorTextContains('main', 'A key opens a door');
        self::assertSelectorExists('a.language-switch[href="/kuest/mnogolikata-duma?choose_language=bg"]');
        $page = $this->client->request('GET', '/en/quests?trudnost=2');
        self::assertSelectorExists('[data-live-url-value^="/en/_components/"]');
        self::assertSame('/kuesti?trudnost=2&choose_language=bg', $page->filter('.language-switch')->attr('href'));
        self::assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', $page->filter('main')->text());
        $this->client->request('GET', '/en');
        self::assertSelectorExists('turbo-frame[src="/en/card-of-the-day"]');
        self::assertSelectorExists('a.site-account[href="/en/login"]');
        self::assertSelectorExists('html[lang="en"]');
    }

    public function testOnlyTheSwitcherSetsALanguagePreference(): void
    {
        $this->loadFixtures();
        $this->client->request('GET', '/en');
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        $page = $this->client->request('GET', '/');
        self::assertSelectorExists('html[lang=bg]');
        $this->client->click($page->filter('.language-switch')->link());
        self::assertResponseRedirects('/en', 303);
        $response = $this->client->getResponse();
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $cookie = $response->headers->getCookies()[0];
        self::assertSame('zanimalnik_language', $cookie->getName());
        self::assertSame('en', $cookie->getValue());
        self::assertSame('/', $cookie->getPath());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', $cookie->getSameSite());
        self::assertEqualsWithDelta(strtotime('+1 year'), $cookie->getExpiresTime(), 5);
        $this->client->request('GET', '/kuesti');
        self::assertSelectorExists('html[lang=bg]');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/en', 302);
        $page = $this->client->followRedirect();
        self::assertSelectorExists('html[lang=en]');
        $this->client->click($page->filter('.language-switch')->link());
        self::assertResponseRedirects('/', 303);
        self::assertSame('bg', $this->client->getResponse()->headers->getCookies()[0]->getValue());
        $this->client->followRedirect();
        self::assertSelectorExists('html[lang=bg]');
    }

    public function testPrefetchAndInvalidChoiceDoNotSetACookie(): void
    {
        $this->loadFixtures();
        $this->client->request('GET', '/en?choose_language=en', [], [], ['HTTP_SEC_PURPOSE' => 'prefetch']);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        $this->client->request('GET', '/en?choose_language=bg');
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        $this->client->request('GET', 'https://localhost/en/quests?trudnost=2&choose_language=en');
        self::assertResponseRedirects('/en/quests?trudnost=2', 303);
        self::assertTrue($this->client->getResponse()->headers->getCookies()[0]->isSecure());
    }

    public function testEnglishLoginFailureAndReturnToQuest(): void
    {
        $this->loadFixtures();
        $this->createUser('reader@example.com', []);
        $origin = ['HTTP_ORIGIN' => 'http://localhost'];
        $page = $this->client->request('GET', '/en/login?kam=/en/quest/nekazanoto');
        $this->client->submit($page->filter('form')->form(['_username' => 'reader@example.com', '_password' => 'wrong']), [], $origin);
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.form-error', 'Incorrect email or password.');
        $this->client->submit($page->filter('form')->form(['_username' => 'reader@example.com', '_password' => 'test-password-123']), [], $origin);
        self::assertResponseRedirects('/en/quest/nekazanoto');
    }

    public function testEnglishJournalRemainsPrivate(): void
    {
        $this->loadFixtures();
        $user = $this->createUser('private@example.com', []);
        foreach (['/en/journal', '/en/journal/questions', '/en/profile'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/en/login');
        }
        $this->client->loginUser($user);
        foreach (['/en/journal', '/en/journal/questions', '/en/profile', '/en/journal/quests'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('html[lang="en"]');
            self::assertSelectorNotExists('link[hreflang]');
        }
        $this->client->request('GET', '/admin/translations');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/en/logout');
        self::assertResponseRedirects('/en');
    }

    public function testMissingContentAndImmediateSafeEditorialChanges(): void
    {
        $this->loadFixtures();
        $this->em->persist((new Joke())->setText('Нова смешка')->setIsActive(true));
        $this->em->flush();
        $this->client->loginUser($this->createUser('admin@example.com', [User::ROLE_ADMIN]));
        $this->client->request('GET', '/en/jokes');
        self::assertSelectorTextContains('.translation-pending', 'English translation coming soon');
        $address = '/admin/translations?group=jokes&status=missing';
        $page = $this->client->request('GET', $address);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('form[id^="t-"]', 'Нова смешка');
        $form = $page->filter('form[id^="t-"] button')->form();
        $this->client->request('POST', $address, ['id' => $form['id']->getValue(), 'english' => 'fake']);
        self::assertResponseStatusCodeSame(403);
        $this->client->submit($form, ['english' => 'New joke <script>bad()</script>']);
        self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/en/jokes');
        self::assertSelectorTextContains('main', 'New joke <script>bad()</script>');
        self::assertSelectorNotExists('.joke-note script, .translation-pending');
        $this->client->request('GET', '/shegi');
        self::assertSelectorTextContains('main', 'Нова смешка');
        $this->client->request('GET', $address);
        self::assertSelectorNotExists('form[id^="t-"]');
        $page = $this->client->request('GET', '/admin/translations?group=jokes&status=custom');
        $this->client->submit($page->filter('form[id^="t-"] button')->form(), ['english' => '']);
        self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/en/jokes');
        self::assertSelectorTextContains('.translation-pending', 'English translation coming soon');
    }

    public function testInterfaceEditsPreservePlaceholders(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', [User::ROLE_ADMIN]));
        $page = $this->client->request('GET', '/admin/translations?group=buro&q='.urlencode('Страница %page%'));
        $form = $page->filter('form[id^="t-"] button')->form();
        $this->client->submit($form, ['english' => 'Page %page%']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'променливи');
        $page = $this->client->request('GET', '/admin/translations?group=messages&q='.urlencode('Към съдържанието'));
        $this->client->submit($page->filter('form[id^="t-"] button')->form(), ['english' => 'Jump to the good bit']);
        self::assertResponseStatusCodeSame(303);
        $this->client->request('GET', '/en');
        self::assertSelectorTextContains('.skip-link', 'Jump to the good bit');
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('.skip-link', 'Към съдържанието');
    }

    public function testSameGuestDrawAndAllEnglishCardTexts(): void
    {
        $this->loadFixtures();
        $en = static::getContainer()->get(TranslatorBagInterface::class)->getCatalogue('en');
        foreach (json_decode(file_get_contents(__DIR__.'/../../resources/tarot/cards.json'), true, flags: JSON_THROW_ON_ERROR) as $card) {
            foreach ([$card['name'], ...array_values($card['upright']), ...array_values($card['reversed'])] as $text) {
                self::assertTrue($en->defines($text, 'content'), $text);
            }
        }
        $page = $this->client->request('GET', '/karta-na-denya');
        $image = $page->filter('main img')->attr('src');
        $page = $this->client->request('GET', '/en/card-of-the-day');
        self::assertSame($image, $page->filter('main img')->attr('src'));
        self::assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', $page->filter('main')->text());
    }

    public function testOracleUsesPageLanguageWithoutCallingTheApi(): void
    {
        $stack = new RequestStack();
        $request = new Request();
        $request->setLocale('en');
        $stack->push($request);
        $oracle = new class('', '', $stack) extends Oracle {
            protected function request(string $instructions, string $input, ?array $format = null): array
            {
                return ['answer' => $instructions, 'tokens' => 0];
            }
        };
        $response = $oracle->ask(['name' => 'Луната', 'keywords' => 'сънища', 'reversed' => false], 'My private question');
        self::assertStringContainsString('natural English', $response['answer']);
        self::assertStringNotContainsString('My private question', $response['answer']);
    }
}
