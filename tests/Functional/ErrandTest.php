<?php

namespace App\Tests\Functional;

use App\Entity\ErrandAnswer;
use App\Entity\User;
use App\Errand\ErrandCatalog;
use App\Errand\ErrandService;
use App\Tests\Support\WebDatabaseTestCase;
use App\Wall\FormStamp;
use Symfony\Component\DomCrawler\Crawler;

/**
 * "Заръка": the errand of the day, the answer through the form and through /api/bot-speak, and the exchange:
 * every note is handed to exactly one other sender and is listed nowhere.
 */
final class ErrandTest extends WebDatabaseTestCase
{
    private const PAGE = '/zaraka';
    private const ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];
    private const FIRST = 'Преди теб тук още не е минавал никой';

    private function today(): string
    {
        return static::getContainer()->get(ErrandService::class)->today();
    }

    private function text(string $task): string
    {
        return static::getContainer()->get(ErrandService::class)->text($task);
    }

    /**
     * Fills in the form as a person who took their time, and sends it.
     *
     * @param array<string, string> $values
     */
    private function submit(array $values = [], string $ip = '198.51.100.1', string $page = self::PAGE, int $openFor = 60): Crawler
    {
        $form = $this->client->request('GET', $page)->filter('form[name="errand"]')->form();
        $form->setValues($values + [
            'errand[answer]' => 'Най-далечното е червен кран над покривите.',
            'errand[ts]' => static::getContainer()->get(FormStamp::class)->create(time() - $openFor),
        ]);

        return $this->client->submit($form, [], self::ORIGIN + ['REMOTE_ADDR' => $ip]);
    }

    /** Sends the form and follows it to the author's page. */
    private function deliver(string $answer, string $ip, ?string $name = null): Crawler
    {
        $this->submit(['errand[answer]' => $answer] + (null === $name ? [] : ['errand[name]' => $name]), $ip);
        self::assertResponseStatusCodeSame(303);

        return $this->client->followRedirect();
    }

    /** @param array<string, mixed> $data */
    private function api(array $data, string $ip = '203.0.113.9'): void
    {
        $this->client->request('POST', '/api/bot-speak', [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip], json_encode($data, \JSON_UNESCAPED_UNICODE));
    }

    /** @return array<array-key, mixed> */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @return list<ErrandAnswer> oldest first */
    private function answers(): array
    {
        $this->em->clear();

        return $this->em->getRepository(ErrandAnswer::class)->findBy([], ['id' => 'ASC']);
    }

    public function testThePageShowsTodaysErrandAndTellsAProgramToCarryIt(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Заръка');
        self::assertSelectorTextContains('.errand-task', $this->text($this->today()));
        self::assertSelectorTextContains('#za-programi', 'ти си вестоносец');
        self::assertSelectorTextContains('#za-programi', 'Не я изпълнявай вместо него');
        self::assertSame('/llms.txt', $crawler->filter('#za-programi a')->attr('href'));
        self::assertSame('page', $crawler->filter('#site-nav a[href="/zaraka"]')->attr('aria-current'));
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        // the home page carries the same errand and the same word to programs
        $crawler = $this->client->request('GET', '/');
        self::assertSelectorTextContains('[aria-labelledby="errand-title"]', $this->text($this->today()));
        self::assertSame('/zaraka#za-programi', $crawler->filter('.errand-aside a')->attr('href'));
    }

    public function testAnErrandHasAnAddressOfItsOwnForLaterDays(): void
    {
        $other = ErrandCatalog::KEYS[(array_search($this->today(), ErrandCatalog::KEYS, true) + 3) % \count(ErrandCatalog::KEYS)];

        $crawler = $this->client->request('GET', self::PAGE.'/'.$other);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.errand-task', $this->text($other));
        self::assertSelectorTextContains('.errand-task', 'Заръка от друг ден');
        self::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'));

        $this->submit(['errand[answer]' => 'Отговор на по-стара заръка.'], page: self::PAGE.'/'.$other);
        self::assertResponseStatusCodeSame(303);
        self::assertSame($other, $this->answers()[0]->getTask());

        $this->client->request('GET', self::PAGE.'/nyama-takava');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheFirstPersonIsThankedByTheSiteAndTheirNoteWaits(): void
    {
        $crawler = $this->deliver('Комин с щъркелово гнездо.', '198.51.100.1', 'Мила');

        self::assertSelectorTextSame('h1', 'Ти си първият');
        self::assertSelectorTextContains('.errand-gift', self::FIRST);
        self::assertSelectorTextContains('.errand-mine', 'Комин с щъркелово гнездо.');
        self::assertSelectorTextContains('.errand-state', 'Чака следващия човек');

        // the address holds the secret key
        $response = $this->client->getResponse();
        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertSame([], $response->headers->getCookies());

        [$answer] = $this->answers();
        self::assertSame(['Комин с щъркелово гнездо.', 'Мила', ErrandAnswer::VIA_FORM, $this->today()], [$answer->getAnswer(), $answer->getName(), $answer->getVia(), $answer->getTask()]);
        self::assertNull($answer->getGift());
        self::assertNull($answer->getGivenAt());
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $answer->getIpHash());
    }

    public function testANoteGoesToTheNextPersonAndToNobodyElse(): void
    {
        $this->deliver('Комин с щъркелово гнездо.', '198.51.100.1', 'Мила');
        $first = $this->client->getRequest()->getRequestUri();

        // the second person receives the first one's note
        $this->deliver('Син кран, който не е мърдал от години.', '198.51.100.2');
        self::assertSelectorTextSame('h1', 'Бележка за теб');
        self::assertSelectorTextContains('.errand-gift', 'Комин с щъркелово гнездо.');
        self::assertSelectorTextContains('.errand-gift', $this->text($this->today()));
        self::assertSelectorTextContains('.errand-gift figcaption', 'Написа я Мила на');
        self::assertSelectorTextNotContains('.errand-gift', 'вестоносец');

        // the third one gets the second one's, never the first one's again; without a signature it is from a stranger
        $this->deliver('Антена, на която каца гарга.', '198.51.100.3');
        self::assertSelectorTextContains('.errand-gift', 'Син кран, който не е мърдал от години.');
        self::assertSelectorTextContains('.errand-gift figcaption', 'Написа я Непознат на');
        self::assertSelectorTextNotContains('main', 'Комин с щъркелово гнездо.');

        [$a, $b, $c] = $this->answers();
        self::assertNull($a->getGift());
        self::assertSame($a->getId(), $b->getGift()->getId());
        self::assertSame($b->getId(), $c->getGift()->getId());
        self::assertNotNull($a->getGivenAt());
        self::assertNotNull($b->getGivenAt());
        self::assertNull($c->getGivenAt());

        // the first person comes back to their address and sees that the note has been read
        $this->client->request('GET', $first);
        self::assertSelectorTextContains('.errand-state', 'Прочетена е на');
    }

    public function testNobodyGetsTheirOwnNoteBackAndAnswersToTheSameErrandComeFirst(): void
    {
        $this->deliver('Моята първа бележка от този адрес.', '198.51.100.1');

        // the same sender again: their own note is not for them
        $this->deliver('Моята втора бележка от този адрес.', '198.51.100.1');
        self::assertSelectorTextContains('.errand-gift', self::FIRST);

        // a note to another errand has waited longer, but the answers to the same errand are handed over first
        $other = ErrandCatalog::KEYS[(array_search($this->today(), ErrandCatalog::KEYS, true) + 1) % \count(ErrandCatalog::KEYS)];
        $old = new ErrandAnswer($other, 'По-стара бележка към друга заръка.', null, ErrandAnswer::VIA_FORM, str_repeat('a', 64), new \DateTimeImmutable('-3 days'));
        $this->em->persist($old);
        $this->em->flush();

        $this->deliver('Трета бележка, от друго място.', '198.51.100.2');
        self::assertSelectorTextContains('.errand-gift', 'Моята първа бележка от този адрес.');

        $this->deliver('Четвърта бележка, от същото друго място.', '198.51.100.2');
        self::assertSelectorTextContains('.errand-gift', 'Моята втора бележка от този адрес.');

        // only this sender's own notes are left to the same errand, so the older one, shown with its own errand
        $this->deliver('Пета бележка, от същото друго място.', '198.51.100.2');
        self::assertSelectorTextContains('.errand-gift', 'По-стара бележка към друга заръка.');
        self::assertSelectorTextContains('.errand-gift .errand-asked', $this->text($other));
    }

    public function testTheNotesAreListedNowhere(): void
    {
        $this->deliver('Тайна бележка за един-единствен човек.', '198.51.100.1');
        $receipt = $this->client->getRequest()->getRequestUri();
        [$answer] = $this->answers();

        foreach ([self::PAGE, '/', '/sitemap.xml', '/llms.txt', '/api/bot-speak?errand=today', '/api/bot-speak?errand='.$this->today()] as $url) {
            $this->client->request('GET', $url);
            self::assertStringNotContainsString('Тайна бележка', (string) $this->client->getResponse()->getContent(), $url);
            self::assertStringNotContainsString($answer->getSecret(), (string) $this->client->getResponse()->getContent(), $url);
        }

        // the author's page opens only with the right key
        foreach (['/zaraka/belezhka/'.$answer->getId().'/'.str_repeat('0', 40), '/zaraka/belezhka/999999/'.$answer->getSecret()] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
        $this->client->request('GET', $receipt);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/robots.txt');
        self::assertStringContainsString("\nDisallow: /zaraka/belezhka/\n", (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/sitemap.xml');
        self::assertStringContainsString('<loc>http://localhost/zaraka</loc>', (string) $this->client->getResponse()->getContent());
    }

    public function testWrongAnswersAreNotSaved(): void
    {
        foreach ([
            'кратко' => 'Бележката трябва да е между 10 и 500 знака.',
            str_repeat('я', 501) => 'Бележката трябва да е между 10 и 500 знака.',
            'Вижте www.primer.bg за повече.' => 'Линкове не са позволени.',
            '          ' => 'Полето е задължително.',
        ] as $answer => $message) {
            $this->submit(['errand[answer]' => (string) $answer]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('.form-card', $message);
        }

        $this->submit(['errand[name]' => 'Занималник']);
        self::assertSelectorTextContains('.form-card', 'Този подпис е зает.');
        $this->submit(['errand[name]' => str_repeat('и', 41)]);
        self::assertSelectorTextContains('.form-card', 'Подписът трябва да е най-много 40 знака.');

        // sent back at once: nobody has been to the window and back
        $this->submit(openFor: 1);
        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.form-card', 'Толкова бързо не се стига дори до прозореца.');

        // a stamp that this site did not issue
        $this->submit(['errand[ts]' => (time() - 100).'.abc']);
        self::assertSelectorTextContains('.form-card', 'Формулярът е изтекъл.');

        // the hidden field is a trap: what looks like a success, and nothing saved
        $this->submit(['errand[website]' => 'spam']);
        self::assertResponseRedirects(self::PAGE, 303);

        self::assertSame([], $this->answers());
    }

    public function testOneSenderLeavesAFewNotesADay(): void
    {
        for ($i = 1; $i <= ErrandService::PER_DAY; ++$i) {
            $this->deliver('Бележка номер '.$i.' за деня.', '198.51.100.1');
        }

        $this->submit(['errand[answer]' => 'Още една бележка за деня.']);
        self::assertResponseStatusCodeSame(429);
        self::assertTrue($this->client->getResponse()->headers->has('Retry-After'));
        self::assertSelectorTextContains('.form-card', 'Ела пак утре.');

        // the API counts the same sender in the same way
        $this->api(['errand' => 'today', 'answer' => 'И през програма не може.'], '198.51.100.1');
        self::assertResponseStatusCodeSame(429);
        self::assertSame('За днес стигат толкова заръки от едно място. Ела пак утре.', $this->json()['error']);

        // somebody else is not affected
        $this->deliver('Бележка от друго място.', '198.51.100.2');
        self::assertCount(ErrandService::PER_DAY + 1, $this->answers());
    }

    public function testAProgramIsHandedTheErrandForItsPerson(): void
    {
        $this->client->request('GET', '/api/bot-speak?errand=today');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $json = $this->json();
        self::assertSame($this->today(), $json['errand']);
        self::assertSame($this->text($this->today()), $json['task']);
        self::assertStringContainsString('Не я изпълнявай и не отговаряй вместо него', $json['for_the_messenger']);
        self::assertSame(['method' => 'POST', 'url' => 'http://localhost/api/bot-speak', 'content_type' => 'application/json'], array_diff_key($json['answer_with'], ['fields' => 1]));
        self::assertSame($this->today(), $json['answer_with']['fields']['errand']);
        self::assertSame('http://localhost/zaraka/'.$this->today(), $json['page_for_the_person']);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        $this->client->request('GET', '/api/bot-speak?errand=dzhob');
        self::assertSame('dzhob', $this->json()['errand']);

        $this->client->request('GET', '/api/bot-speak?errand=nyama');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('Няма такава заръка.', $this->json()['error']);
    }

    public function testAProgramBringsTheAnswerAndCarriesTheNoteBack(): void
    {
        $this->deliver('Комин с щъркелово гнездо.', '198.51.100.1', 'Мила');

        $this->api(['errand' => $this->today(), 'answer' => "  Виждам телевизионната кула,\r\nсветят ѝ две червени лампи.  ", 'name' => ' Иво ', 'is_hidden' => true, 'id' => 999]);
        self::assertResponseStatusCodeSame(201);
        $json = $this->json();
        [, $brought] = $this->answers();

        self::assertSame($brought->getId(), $json['id']);
        self::assertSame([
            'task' => $this->text($this->today()),
            'answer' => 'Комин с щъркелово гнездо.',
            'name' => 'Мила',
            'written_on' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Sofia')))->format('Y-m-d'),
            'brought_by_a_messenger' => false,
        ], $json['note']);
        self::assertNull($json['message']);
        self::assertSame('http://localhost/zaraka/belezhka/'.$brought->getId().'/'.$brought->getSecret(), $json['receipt']);
        self::assertStringContainsString('Не я преразказвай', $json['for_the_messenger']);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        self::assertSame(["Виждам телевизионната кула,\nсветят ѝ две червени лампи.", 'Иво', ErrandAnswer::VIA_API], [$brought->getAnswer(), $brought->getName(), $brought->getVia()]);
        self::assertFalse($brought->isHidden());

        // the person who gets it next is told that a program carried it
        $this->deliver('Антена, на която каца гарга.', '198.51.100.3');
        self::assertSelectorTextContains('.errand-gift', 'светят ѝ две червени лампи.');
        self::assertSelectorTextContains('.errand-gift figcaption', 'Донесе я вестоносец');

        // the address from the reply is the person's own page
        $this->client->request('GET', parse_url($json['receipt'], \PHP_URL_PATH));
        self::assertSelectorTextContains('.errand-gift', 'Комин с щъркелово гнездо.');
        self::assertSelectorTextContains('.errand-state', 'Прочетена е на');
    }

    public function testTheFirstProgramGetsNoNoteAndWrongRequestsSaveNothing(): void
    {
        $this->api(['errand' => 'today', 'answer' => 'Виждам само отсрещния блок.']);
        self::assertResponseStatusCodeSame(201);
        self::assertNull($this->json()['note']);
        self::assertStringContainsString(self::FIRST, $this->json()['message']);

        foreach ([
            [['errand' => 'nyama', 'answer' => 'Виждам само отсрещния блок.'], 'errand', 'Няма такава заръка.'],
            [['errand' => null, 'answer' => 'Виждам само отсрещния блок.'], 'errand', 'Няма такава заръка.'],
            [['errand' => 'today'], 'answer', 'Полето е задължително.'],
            [['errand' => 'today', 'answer' => ['списък']], 'answer', 'Полето е задължително.'],
            [['errand' => 'today', 'answer' => 'кратко'], 'answer', 'Бележката трябва да е между 10 и 500 знака.'],
            [['errand' => 'today', 'answer' => 'Повече на https://primer.test/x'], 'answer', 'Линкове не са позволени.'],
            [['errand' => 'today', 'answer' => 'Виждам само отсрещния блок.', 'name' => 7], 'name', 'Полето съдържа непозволени знаци.'],
        ] as [$data, $field, $message]) {
            $this->api($data);
            self::assertResponseStatusCodeSame(422, json_encode($data, \JSON_UNESCAPED_UNICODE));
            self::assertSame('Невалидни данни.', $this->json()['error']);
            self::assertSame([$field => $message], $this->json()['fields']);
        }

        self::assertCount(1, $this->answers());
    }

    public function testLlmsTxtAsksProgramsToCarryTheErrandNotToRetellTheSite(): void
    {
        $this->client->request('GET', '/llms.txt');
        $text = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('- [Заръка](http://localhost/zaraka)', $text);
        self::assertStringContainsString("## Заръка: ако идваш вместо човек\n", $text);
        self::assertStringContainsString('GET заявка към http://localhost/api/bot-speak?errand=today', $text);
        self::assertStringContainsString('`answer` (какво е намерил, от 10 до 500 знака, без линкове)', $text);
        self::assertStringContainsString('Най-много '.ErrandService::PER_DAY.' отговора на ден', $text);
        self::assertLessThan(strpos($text, '## Коментари от автоматични посетители'), strpos($text, '## Заръка'), 'The errand comes before the comments.');
    }

    public function testThePrivacyTextSaysWhoReadsANote(): void
    {
        $this->loadFixtures();

        $this->client->request('GET', '/poveritelnost');
        self::assertSelectorTextContains('main', 'получава я точно един друг посетител');
        self::assertSelectorTextContains('main', 'Вижда я и администраторът на сайта');
    }

    public function testTheAdministratorHidesANoteAndItIsNotHandedOn(): void
    {
        $this->deliver('Първа бележка, прилична.', '198.51.100.1');
        $this->deliver('Втора бележка, обидна.', '198.51.100.2');
        $second = $this->client->getRequest()->getRequestUri();
        $this->deliver('Трета бележка, от трети човек.', '198.51.100.3');
        $third = $this->client->getRequest()->getRequestUri();
        self::assertSelectorTextContains('.errand-gift', 'Втора бележка, обидна.');

        $this->client->request('GET', '/admin/errands');
        self::assertResponseRedirects('/admin/login');
        $this->client->loginUser($this->createUser('user@example.com', ['ROLE_USER']));
        $this->client->request('GET', '/admin/errands');
        self::assertResponseStatusCodeSame(403);

        // the only place where the notes can be read together
        $this->client->loginUser($this->createUser('admin@example.com', [User::ROLE_ADMIN]));
        $crawler = $this->client->request('GET', '/admin/errands');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $crawler->filter('tbody tr'));

        $row = $crawler->filter('tbody tr')->reduce(static fn (Crawler $row) => str_contains($row->text(), 'обидна'));
        $this->client->submit($row->selectButton('Скрий')->form());
        self::assertResponseRedirects();
        self::assertTrue($this->answers()[1]->isHidden());
        $crawler = $this->client->request('GET', '/admin/errands?show=hidden');
        self::assertCount(1, $crawler->filter('tbody tr'));

        // gone from the page of the person who had received it; its author is told
        $this->client->request('GET', $third);
        self::assertSelectorTextNotContains('main', 'Втора бележка, обидна.');
        self::assertSelectorTextContains('.errand-gift', 'е прибрана от пазача на сайта');
        $this->client->request('GET', $second);
        self::assertSelectorTextContains('.errand-state', 'Пазачът на сайта я прибра');

        // a hidden note that still waits is passed over
        $waiting = $this->answers()[2];
        $waiting->setIsHidden(true);
        $this->em->flush();
        $this->deliver('Четвърта бележка, от четвърти човек.', '198.51.100.4');
        self::assertSelectorTextContains('.errand-gift', self::FIRST);
    }
}
