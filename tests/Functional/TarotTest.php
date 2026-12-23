<?php

namespace App\Tests\Functional;

use App\Tarot\DailyCard;
use App\Tarot\GuestPass;
use App\Tarot\Oracle;
use App\Tarot\Readings;
use App\Tests\Support\WebDatabaseTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TraceableAdapter;

final class TarotTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->em->getConnection()->executeStatement('DELETE FROM tarot_usage');
        $this->em->getConnection()->executeStatement('DELETE FROM tarot_guest_reading');
    }

    public function testDeletingAccountAlsoWorksWithoutDatabaseCascades(): void
    {
        $db = $this->em->getConnection();
        $user = $this->createUser('remove@example.org', []);
        $id = $user->getId();
        $other = $this->createUser('keep@example.org', [])->getId();
        $day = DailyCard::today();
        $service = new Readings($db, new Oracle('', ''), 0, __DIR__);
        // MariaDB LIKE copies columns and indexes but omits foreign keys.
        $db->executeStatement('CREATE TEMPORARY TABLE copy_tarot_draw LIKE tarot_draw');
        $db->executeStatement('ALTER TABLE copy_tarot_draw RENAME TO tarot_draw');
        $db->executeStatement('CREATE TEMPORARY TABLE copy_tarot_reading LIKE tarot_reading');
        $db->executeStatement('ALTER TABLE copy_tarot_reading RENAME TO tarot_reading');
        try {
            foreach ([$id, $other] as $owner) {
                // Legacy daily draws must still be removed with their owner.
                $db->insert('tarot_draw', [
                    'user_id' => $owner, 'draw_date' => $day, 'card_id' => 1, 'reversed' => 0,
                ]);
                $db->insert('tarot_reading', [
                    'user_id' => $owner, 'draw_date' => $day, 'card_id' => 3, 'reversed' => 1,
                    'question' => 'Как?', 'model' => 'test', 'created_at' => $day, 'attempts' => 1,
                ]);
            }
            $this->em->remove($user);
            $this->em->flush();
            self::assertSame([$other], array_map('intval', $db->fetchFirstColumn('SELECT user_id FROM tarot_draw')));
            self::assertFalse($service->find($id, $day));
            self::assertNotFalse($service->find($other, $day));
        } finally {
            $db->executeStatement('DROP TEMPORARY TABLE tarot_reading, tarot_draw');
        }
    }

    public function testBrowserKeepsItsOwnCardWithoutSavingHistory(): void
    {
        $path = '/karta-na-denya';
        $first = $this->client->request('GET', $path)->filter('article img')->attr('src');
        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $cookie->getValue());
        $again = $this->client->request('GET', $path)->filter('article img')->attr('src');
        self::assertSame($first, $again);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $path);
        $other = $this->client->getResponse()->headers->getCookies()[0];
        self::assertNotSame($cookie->getValue(), $other->getValue());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM tarot_draw'));
    }

    public function testGuestCardNeverServesThePreviousDeploysMenuOrStylesheet(): void
    {
        $day = DailyCard::today();
        $browser = str_repeat('b', 32);
        $draw = static::getContainer()->get(DailyCard::class)->draw($day, $browser);
        $this->client->getCookieJar()->set(new Cookie(GuestPass::COOKIE, $browser, null, '/karta-na-denya', 'localhost'));

        // cache.app survives deployments. Reproduce a previously rendered guest page.
        $cache = new TraceableAdapter(new ArrayAdapter());
        static::getContainer()->set('cache.app', $cache);
        $oldKey = 'tarot.daily.v2.'.$day.'.'.hash('sha256', 'http://localhost'.json_encode($draw));
        $cache->get($oldKey, static fn () => '<link rel="stylesheet" href="/assets/styles/obsolete.css"><button class="menu-toggle">Меню</button>');

        $this->client->request('GET', '/karta-na-denya');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.menu-toggle, link[href*="obsolete.css"]');
        self::assertSelectorCount(5, '#site-nav a');
        self::assertSelectorExists('#today-card img[src="/images/tarot/'.$draw['card_id'].'.webp"]');
        $card = $cache->getItem(sprintf('tarot.card.%s.%d.%d', $day, $draw['card_id'], $draw['reversed']))->get();
        self::assertIsArray($card);
        self::assertSelectorTextSame('#today-card h2', $card['name']);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function testTarotTabsAndIllustrationCredits(): void
    {
        $page = $this->client->request('GET', '/karta-na-denya');
        $card = $page->filter('#today-card img')->attr('src');
        self::assertSelectorNotExists('#today-card nav');
        self::assertSelectorNotExists('main a[href*="commons.wikimedia.org"]');
        self::assertSelectorTextNotContains('main', 'Памела Колман Смит');
        self::assertSelectorCount(2, 'nav[aria-label="Таро"] a');
        self::assertSelectorTextSame('.account-tabs [aria-current="page"]', 'Карта на деня');

        $page = $this->client->click($page->filter('.account-tabs')->selectLink('Виртуална врачка')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.account-tabs [aria-current="page"]', 'Виртуална врачка');
        self::assertSelectorNotExists('#today-card');
        self::assertSelectorNotExists('main a[href*="commons.wikimedia.org"]');
        $page = $this->client->click($page->filter('.account-tabs')->selectLink('Карта на деня')->link());
        self::assertSame($card, $page->filter('#today-card img')->attr('src'));

        $this->client->request('GET', '/za-sajta');
        self::assertSelectorTextContains('.prose-quest', 'Памела Колман Смит');
        self::assertSelectorTextContains('.prose-quest', 'Саския Янсен');
        self::assertSelectorCount(1, 'main a[href*="commons.wikimedia.org"]');
        $this->client->request('GET', '/poveritelnost');
        self::assertSelectorNotExists('#ilyustratsii');
    }

    public function testGuestsAndPersonalHistoryWithoutKey(): void
    {
        $this->client->request('GET', '/karta-na-denya');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('textarea');
        $this->client->request('POST', '/karta-na-denya/vapros');
        self::assertResponseStatusCodeSame(403);

        $user = $this->createUser('cards@example.org', []);
        $this->client->loginUser($user);
        for ($i = 0; $i < 2; ++$i) {
            $this->client->request('GET', '/karta-na-denya');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('.account-tabs a[href="/karta-na-denya/vapros"]');
            $this->client->request('GET', '/karta-na-denya/vapros');
            self::assertSelectorTextContains('#vrachka', 'Врачката си почива');
        }
        $db = $this->em->getConnection();
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_draw'));
        self::assertSame(156, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_meaning'));
        $this->client->request('POST', '/karta-na-denya/vapros', ['question' => 'Как?']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testFormValidationRetryAndPrivateAnswer(): void
    {
        $this->client->disableReboot();
        $oracle = new class('', 'fake') extends Oracle {
            public int $calls = 0;

            public function enabled(): bool
            {
                return true;
            }

            public function ask(array $card, string $question): array
            {
                if (1 === ++$this->calls) {
                    throw new \RuntimeException('Offline');
                }

                return ['answer' => '<b>Личен отговор</b> '.$card['name'].' '.$question, 'tokens' => 80];
            }
        };
        static::getContainer()->set(Oracle::class, $oracle);
        $user = $this->createUser('form@example.org', []);
        $other = $this->createUser('other@example.org', []);
        $this->client->loginUser($user);
        $page = $this->client->request('GET', '/karta-na-denya/vapros');
        self::assertSelectorExists('[data-controller="counter"] textarea#question[maxlength="200"][aria-describedby="question_counter"]');
        self::assertSelectorExists('#question_counter[data-counter-target="output"]');
        self::assertSelectorExists('progress[data-counter-target="progress"][hidden]');
        self::assertSelectorTextNotContains('#vrachka', 'в този браузър до полунощ');
        $token = $page->filter('#vrachka input[name="_token"]')->attr('value');
        $url = '/karta-na-denya/vapros';
        $this->client->request('POST', $url, ['_token' => $token, 'question' => str_repeat('а', 201)]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $oracle->calls);
        $this->client->request('POST', $url, ['_token' => $token, 'question' => 'Как да уча?']);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('#vrachka', 'Странична задача');
        $this->client->submit($page->selectButton('Опитай пак')->form());
        $this->client->followRedirect();
        $this->client->request('GET', '/karta-na-denya/vapros');
        self::assertSelectorTextContains('#vrachka', '<b>Личен отговор</b>');
        self::assertSelectorNotExists('#vrachka b');
        self::assertSame(2, $oracle->calls);
        $this->client->loginUser($other);
        $this->client->request('GET', '/karta-na-denya/vapros');
        self::assertSelectorExists('#question');
        self::assertSelectorTextNotContains('#vrachka', 'Как да уча?');
    }

    public function testGuestQuestionIsPrivateAndLimitedByBrowserOnly(): void
    {
        $this->client->disableReboot();
        $oracle = new class('', 'fake') extends Oracle {
            public int $calls = 0;

            public function enabled(): bool
            {
                return true;
            }

            public function ask(array $card, string $question): array
            {
                ++$this->calls;

                return ['answer' => 'Отговор за госта', 'tokens' => 28];
            }
        };
        static::getContainer()->set(Oracle::class, $oracle);
        $db = $this->em->getConnection();
        $url = '/karta-na-denya/vapros';
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="counter"] textarea#question[maxlength="200"][aria-describedby="question_counter"]');
        self::assertSelectorTextSame('#question_counter[data-counter-target="output"]', 'До 200 знака.');
        self::assertSelectorExists('progress[data-counter-target="progress"][hidden]');
        self::assertSelectorTextContains('#vrachka', 'Врачката ще я разтълкува според въпроса ти.');
        self::assertSelectorTextSame('.oracle-guest-note', 'Можеш да зададеш един въпрос на ден. Тълкуването остава достъпно в този браузър до полунощ.');
        self::assertSelectorNotExists('article img');
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_guest_reading'));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_usage'));
        $form = $page->selectButton('Изтегли карта')->form(['question' => 'Личен въпрос?']);
        $this->client->submit($form);
        self::assertResponseRedirects($url, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#vrachka', 'Отговор за госта');
        self::assertSelectorExists('article img');
        $this->client->submit($form);
        $this->client->request('GET', $url, [], [], ['REMOTE_ADDR' => '192.0.2.16']);
        self::assertSelectorTextContains('#vrachka', 'Личен въпрос?');
        self::assertSelectorNotExists('textarea');

        $this->client->getCookieJar()->clear();
        $other = $this->client->request('GET', $url);
        self::assertSelectorExists('#question');
        self::assertSelectorTextNotContains('#vrachka', 'Личен въпрос?');
        self::assertSelectorNotExists('article img');
        $this->client->submit($other->selectButton('Изтегли карта')->form(['question' => 'Друг?']));
        self::assertResponseRedirects($url, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#vrachka', 'Друг?');
        self::assertSelectorTextNotContains('#vrachka', 'Личен въпрос?');
        self::assertSame(2, $oracle->calls);
        self::assertSame(2, (int) $db->fetchOne('SELECT requests FROM tarot_usage'));
        self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_guest_reading'));
        $db->executeStatement('UPDATE tarot_guest_reading SET draw_date = DATE_SUB(draw_date, INTERVAL 1 DAY)');
        (new Readings($db, $oracle, 1, __DIR__))->forgetGuests();
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_guest_reading'));
    }

    public function testGuestRecoversAnExpiredQuestionAndCanChooseToSignIn(): void
    {
        $this->client->disableReboot();
        static::getContainer()->set(Oracle::class, new class('', 'fake') extends Oracle {
            public function enabled(): bool
            {
                return true;
            }
        });
        $this->createUser('draft@example.org', []);
        $url = '/karta-na-denya/vapros';
        $text = 'Какво означава </textarea><b>това</b>?';
        $page = $this->client->request('GET', $url);
        $form = $page->selectButton('Изтегли карта')->form(['question' => $text]);
        $this->client->getCookieJar()->clear();
        $page = $this->client->submit($form);
        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('[role="alert"]', 'Формата изтече');
        self::assertSelectorTextSame('#question', $text);
        self::assertSelectorNotExists('#oracle b');
        self::assertSelectorExists('button.site-account[form="oracle"]');
        $this->client->request('POST', $url, ['login' => '1', 'question' => $text,
            '_token' => $page->filter('#oracle input[name="_token"]')->attr('value')]);
        self::assertResponseRedirects(null, 303);
        $login = $this->client->followRedirect();
        self::assertSelectorExists('input[name="_target_path"][value="/karta-na-denya/vapros"]');
        $this->client->submit($login->filter('form')->form(['_username' => 'draft@example.org',
            '_password' => 'test-password-123']), [], ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseRedirects($url);
        $this->client->followRedirect();
        self::assertSelectorTextSame('#question', $text);
        self::assertSelectorExists('#guess');
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM tarot_usage'));
        $this->client->request('GET', $url);
        self::assertSelectorTextSame('#question', '');
    }

    public function testOnlyOneDrawRetriesAndBudget(): void
    {
        $day = DailyCard::today();
        $db = $this->em->getConnection();
        $first = $this->createUser('one@example.org', [])->getId();
        $next = $this->createUser('two@example.org', [])->getId();
        $oracle = new class('', 'fake') extends Oracle {
            public array $calls = [];
            public bool $fail = true;

            public function enabled(): bool
            {
                return true;
            }

            public function ask(array $card, string $question): array
            {
                $this->calls[] = [$card, $question];

                return ['answer' => $this->fail ? null : $card['name'].' '.$question, 'tokens' => 20];
            }
        };
        $service = new Readings($db, $oracle, 6, __DIR__);
        $service->submit($first, $day, 'Къде?');
        $service->submit($first, $day, 'Подмяна?');
        for ($i = 0; $i < 5; ++$i) {
            $service->submit($first, $day, null);
        }
        self::assertSame(array_fill(0, 4, $oracle->calls[0]), $oracle->calls);
        self::assertNull($service->find($first, $day)['answer']);
        self::assertFalse($service->find($next, $day));

        $oracle->fail = false;
        $service->submit($next, $day, 'Кога?');
        $service->submit($next, $day, null);
        $service->submit($next, $day, 'Друг?');
        self::assertCount(5, $oracle->calls);
        self::assertStringContainsString('Кога?', $service->find($next, $day)['answer']);
        $third = $this->createUser('three@example.org', [])->getId();
        $limited = new Readings($db, $oracle, 5, __DIR__);
        $limited->submit($third, $day, 'Защо?');
        self::assertFalse($service->find($third, $day));
        self::assertSame(100, (int) $db->fetchOne('SELECT tokens FROM tarot_usage WHERE draw_date = ?', [$day]));
    }
}
