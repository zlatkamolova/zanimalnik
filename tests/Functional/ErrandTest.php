<?php

namespace App\Tests\Functional;

use App\Command\PostDeployCommand;
use App\Entity\ErrandAnswer;
use App\Entity\User;
use App\Errand\ErrandCatalog;
use App\Errand\ErrandService;
use App\Tests\Support\WebDatabaseTestCase;
use App\Errand\ErrandPocket;
use App\Wall\FormStamp;
use App\Wall\WallCommentService;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

/**
 * "Заръка": the errand of the day, the answer through the form and through /api/bot-speak, and the exchange:
 * every note is handed to exactly one other sender and is listed nowhere.
 */
final class ErrandTest extends WebDatabaseTestCase
{
    private const PAGE = '/zaraka';
    private const ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];
    private const FIRST = 'В момента няма бележка, която да чака';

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

    /** Sends the form and follows it to the author's page; the administrator then lets the note through, unless told not to. */
    private function deliver(string $answer, string $ip, ?string $name = null, bool $approve = true): Crawler
    {
        $this->submit(['errand[answer]' => $answer] + (null === $name ? [] : ['errand[name]' => $name]), $ip);
        self::assertResponseStatusCodeSame(303);
        $crawler = $this->client->followRedirect();
        if ($approve) {
            $this->approveAll();
        }

        return $crawler;
    }

    /** What the administrator does with "Одобри", for every note that waits. */
    private function approveAll(): void
    {
        $this->em->getConnection()->executeStatement('UPDATE errand_answers SET is_approved = 1');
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
        self::assertSelectorTextSame('.page-lead', 'Това не се чете. Това се върши. Всеки ден изпълни по една малка заръка и в замяна ще получиш бележка от непознат.');
        self::assertSelectorTextContains('.errand-how ol', 'Напиши какво намери, усети, чу или видя с две-три изречения. Няма верен отговор.');
        self::assertSelectorTextSame('.errand-how p', 'Бележките не се публикуват никъде. Всяка се дава точно веднъж, от ръка на ръка.');
        self::assertSelectorTextContains('.errand-task', $this->text($this->today()));
        self::assertSelectorExists('form.post-sheet .errand-task img.post-stamp');
        self::assertSelectorExists('.post-tabs a[href="/zaraka/belezhki"]');
        self::assertSelectorTextSame('label[for="errand_answer"]', 'Твоята бележка');
        self::assertSelectorTextContains('#za-programi[hidden]', 'ти си вестоносец');
        self::assertSelectorTextContains('#za-programi', 'Не я изпълнявай вместо него');
        self::assertSame('/llms.txt', $crawler->filter('#za-programi a')->attr('href'));
        self::assertSame('page', $crawler->filter('#site-nav a[href="/zaraka"]')->attr('aria-current'));
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        // the fields with a limit count the characters that are left (assets/controllers/counter_controller.js)
        foreach (['answer' => '500', 'name' => '40'] as $field => $max) {
            $input = $crawler->filter('#errand_'.$field);
            self::assertSame($max, $input->attr('maxlength'));
            self::assertSame('counter', $input->closest('.field')->attr('data-controller'));
            self::assertSame('errand_'.$field.'_help errand_'.$field.'_counter', $input->attr('aria-describedby'));
            self::assertSelectorTextSame('#errand_'.$field.'_counter[data-counter-target="output"]', 'До '.$max.' знака.');
            self::assertCount(1, $input->closest('.field')->filter('progress[data-counter-target="progress"][hidden]'));
        }

        // the home page carries the same errand and the same word to programs
        $crawler = $this->client->request('GET', '/');
        self::assertSelectorTextContains('[aria-labelledby="errand-title"]', $this->text($this->today()));
        self::assertSame('/zaraka#za-programi', $crawler->filter('.errand-aside[hidden] a')->attr('href'));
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

        self::assertSelectorTextSame('h1', $this->text($this->today()));
        self::assertSelectorTextSame('.errand-gift h2', 'Бележка от Занималника');
        self::assertSelectorNotExists('.post-seal');
        self::assertSelectorTextSame('.errand-mine .post-hand', 'Мила');
        self::assertSelectorTextContains('.errand-gift', self::FIRST);
        self::assertSelectorTextContains('.errand-mine', 'Комин с щъркелово гнездо.');
        self::assertSelectorTextContains('.errand-state', 'Чака пазача на сайта');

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
        self::assertSelectorTextSame('.errand-gift h2', 'Бележка от непознат');
        self::assertSelectorTextContains('.errand-gift', 'Комин с щъркелово гнездо.');
        self::assertSelectorCount(1, '.errand-receipt .errand-asked');
        self::assertSelectorTextSame('.errand-receipt header .errand-asked', $this->text($this->today()));
        self::assertSelectorTextSame('.errand-mine blockquote', 'Син кран, който не е мърдал от години.');
        self::assertSelectorNotExists('main .btn');
        self::assertSelectorTextSame('.errand-gift figcaption .post-hand', 'Мила');
        self::assertSelectorExists('.errand-gift time[datetime]');
        self::assertSelectorTextNotContains('.errand-gift', 'вестоносец');

        // the third one gets the second one's, never the first one's again; without a signature it is from a stranger
        $this->deliver('Антена, на която каца гарга.', '198.51.100.3');
        self::assertSelectorTextContains('.errand-gift', 'Син кран, който не е мърдал от години.');
        self::assertSelectorTextSame('.errand-gift figcaption .post-hand', 'Непознат');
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
        self::assertSelectorTextContains('.post-seal', 'ПРОЧЕТЕНА');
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
        $old->setIsApproved(true);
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
        self::assertSelectorTextSame('.errand-receipt header .errand-asked', $this->text($this->today()));
        self::assertSelectorCount(2, '.errand-receipt .errand-asked');
    }

    public function testTheNotesAreListedNowhere(): void
    {
        $this->deliver('Тайна бележка за един-единствен човек.', '198.51.100.1');
        $receipt = $this->client->getRequest()->getRequestUri();
        [$answer] = $this->answers();

        // another visitor: this browser no longer holds the author's key
        $this->client->getCookieJar()->clear();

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
        self::assertStringContainsString("\nDisallow: /zaraka/belezhka/\nDisallow: /zaraka/belezhki\n", (string) $this->client->getResponse()->getContent());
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

    public function testOneSenderLeavesAFewNotesADayAndProgramsAreCountedApart(): void
    {
        for ($i = 1; $i <= ErrandService::PER_DAY; ++$i) {
            $this->deliver('Бележка номер '.$i.' за деня.', '198.51.100.1');
        }

        $this->submit(['errand[answer]' => 'Още една бележка за деня.']);
        self::assertResponseStatusCodeSame(429);
        self::assertTrue($this->client->getResponse()->headers->has('Retry-After'));
        self::assertSelectorTextContains('.form-card', 'Ела пак утре.');

        // somebody else is not affected, and neither is a program from the same address: it has a count of its own
        $this->deliver('Бележка от друго място.', '198.51.100.2');
        $this->api(['errand' => 'today', 'answer' => 'През програма от същия адрес може.'], '198.51.100.1');
        self::assertResponseStatusCodeSame(201);
        self::assertCount(ErrandService::PER_DAY + 2, $this->answers());

        // an assistant brings the answers of many people from one address, so its limit is higher
        self::assertGreaterThan(ErrandService::PER_DAY, ErrandService::API_PER_DAY);
        $sender = static::getContainer()->get(WallCommentService::class)->ipHash('203.0.113.9');
        for ($i = 1; $i < ErrandService::API_PER_DAY; ++$i) {
            $this->em->persist(new ErrandAnswer($this->today(), 'Бележка, донесена от програма.', null, ErrandAnswer::VIA_API, $sender, new \DateTimeImmutable('-1 hour')));
        }
        $this->em->flush();

        $this->api(['errand' => 'today', 'answer' => 'Последната за деня през програма.']);
        self::assertResponseStatusCodeSame(201);
        $this->api(['errand' => 'today', 'answer' => 'Една повече през програма.']);
        self::assertResponseStatusCodeSame(429);
        self::assertTrue($this->client->getResponse()->headers->has('Retry-After'));
        self::assertSame('За днес стигат толкова заръки от едно място. Ела пак утре.', $this->json()['error']);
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
        self::assertFalse($brought->isApproved());
        self::assertStringContainsString('след като я прегледа човек от сайта', $json['for_the_messenger']);
        $this->approveAll();

        // the person who gets it next is told that a program carried it
        $this->deliver('Антена, на която каца гарга.', '198.51.100.3');
        self::assertSelectorTextContains('.errand-gift', 'светят ѝ две червени лампи.');
        self::assertSelectorTextContains('.errand-gift figcaption', 'Донесе я вестоносец');

        // the address from the reply is the person's own page
        $this->client->request('GET', parse_url($json['receipt'], \PHP_URL_PATH));
        self::assertSelectorTextContains('.errand-gift', 'Комин с щъркелово гнездо.');
        self::assertSelectorTextContains('.errand-state', 'Прочетена е на');
        self::assertSelectorTextContains('.post-seal', 'ПРОЧЕТЕНА');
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

    #[WithEnvironmentVariable('BLOG_ENABLED', '1')]
    public function testLlmsTxtAsksProgramsToCarryTheErrandNotToRetellTheSite(): void
    {
        $this->loadFixtures(); // Include a post which accepts API comments.
        $this->client->request('GET', '/llms.txt');
        $text = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('- [Заръка](http://localhost/zaraka)', $text);
        self::assertStringContainsString("## Заръка: ако идваш вместо човек\n", $text);
        self::assertStringContainsString('GET заявка към http://localhost/api/bot-speak?errand=today', $text);
        self::assertStringContainsString('`answer` (какво е намерил, от 10 до 500 знака, без линкове)', $text);
        self::assertStringContainsString('Всяка бележка се преглежда от човек, преди да бъде предадена. Най-много '.ErrandService::API_PER_DAY.' отговора на ден от един адрес.', $text);
        self::assertLessThan(strpos($text, '## Коментари от автоматични посетители'), strpos($text, '## Заръка'), 'The errand comes before the comments.');
    }

    public function testThePrivacyTextSaysWhoReadsANote(): void
    {
        $this->loadFixtures();

        $this->client->request('GET', '/poveritelnost');
        self::assertSelectorTextContains('main', 'получава я точно един друг посетител');
        self::assertSelectorTextContains('main', 'Преди това я прочита администраторът на сайта');
        self::assertSelectorTextContains('main', 'хеш на IP адреса за 30 дни');
        self::assertSelectorTextContains('main', 'в бисквитка за една година');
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
        $crawler = $this->client->request('GET', '/admin/errands?show=all');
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

    public function testANoteIsHandedOnOnlyAfterTheAdministratorApprovesIt(): void
    {
        $admin = $this->createUser('admin@example.com', [User::ROLE_ADMIN]);
        $this->createUser('user@example.com', ['ROLE_USER']);

        // the list for approval was empty: the administrators get one e-mail, nobody else does
        $this->submit(['errand[answer]' => 'Първа бележка, още непрегледана.'], '198.51.100.1');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'to', 'admin@example.com');
        self::assertEmailSubjectContains($email, 'бележка чака одобрение');
        self::assertEmailHtmlBodyContains($email, 'Първа бележка, още непрегледана.');
        self::assertEmailTextBodyContains($email, 'http://localhost/admin/errands?show=pending');
        $first = $this->client->getResponse()->headers->get('Location');

        // it waits, so the next person is thanked by the site; the list is not empty any more, so no second e-mail
        $this->submit(['errand[answer]' => 'Втора бележка, от друг човек.'], '198.51.100.2');
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.errand-gift', self::FIRST);
        self::assertSelectorTextContains('.errand-state', 'Чака пазача на сайта');

        // the administrator sees the ones that wait, oldest first, and lets the first one through
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/errands');
        self::assertSelectorTextContains('.nav-link.active', 'За одобрение (2)');
        self::assertStringContainsString('Първа бележка', $crawler->filter('tbody tr')->first()->text());
        $this->client->submit($crawler->filter('tbody tr')->first()->selectButton('Одобри')->form());
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'одобрена');
        self::assertCount(1, $crawler->filter('tbody tr'));
        [$a, $b] = $this->answers();
        self::assertSame([true, false], [$a->isApproved(), $b->isApproved()]);

        // now it is handed on; the second one still is not
        $this->client->getCookieJar()->clear();
        $this->deliver('Трета бележка, от трети човек.', '198.51.100.3', approve: false);
        self::assertSelectorTextContains('.errand-gift', 'Първа бележка, още непрегледана.');
        $this->deliver('Четвърта бележка, от четвърти човек.', '198.51.100.4', approve: false);
        self::assertSelectorTextContains('.errand-gift', self::FIRST);

        $this->client->request('GET', (string) $first);
        self::assertSelectorTextContains('.errand-state', 'Прочетена е на');
        self::assertSelectorTextContains('.post-seal', 'ПРОЧЕТЕНА');
    }

    public function testTheBrowserRemembersTheVisitorsOwnNotes(): void
    {
        $this->client->request('GET', self::PAGE);
        self::assertSelectorNotExists('.errand-notes');

        $this->submit(['errand[answer]' => 'Бележка, която искам да намеря пак.']);
        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        [$answer] = $this->answers();
        self::assertSame([ErrandPocket::COOKIE, $answer->getId().'.'.$answer->getSecret(), '/zaraka', true], [$cookie->getName(), $cookie->getValue(), $cookie->getPath(), $cookie->isHttpOnly()]);
        self::assertGreaterThan(time() + 360 * 86400, $cookie->getExpiresTime());
        $receipt = $this->client->followRedirect()->getUri();
        self::assertSelectorTextContains('.errand-receipt footer', 'Този браузър ще го помни');

        // the page of the notes works without an account too, from what the browser remembers
        self::assertCount(1, $this->client->request('GET', '/zaraka/belezhki')->filter('.errand-notes li'));
        self::assertSelectorTextContains('.page-lead', 'Този браузър помни последните ти бележки.');
        self::assertSelectorNotExists('.account-tabs');
        self::assertSame('Заръка', $this->client->getCrawler()->filter('#site-nav a[aria-current="page"]')->text());

        $crawler = $this->client->getCrawler();
        self::assertCount(1, $crawler->filter('.errand-notes li'));
        self::assertSame($receipt, $crawler->filter('.errand-notes a')->link()->getUri());
        self::assertSelectorTextContains('.errand-notes', 'Чака преглед');
        self::assertSelectorExists('.post-pending a .post-envelope');
        self::assertSelectorTextNotContains('.errand-notes', 'Бележка, която искам да намеря пак.');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $this->client->request('GET', self::PAGE);
        self::assertSelectorNotExists('.errand-mine, .errand-notes, main a[href^="/zaraka/belezhka/"]');
        self::assertSelectorTextNotContains('main', 'Бележка, която искам да намеря пак.');

        // a note brought by a program is remembered once its person opens the address the program gave them
        $this->api(['errand' => 'today', 'answer' => 'Донесена от програма бележка.']);
        $this->client->request('GET', (string) parse_url($this->json()['receipt'], \PHP_URL_PATH));
        self::assertCount(2, $this->client->getResponse()->headers->getCookies());
        self::assertCount(2, $this->client->request('GET', '/en/errand/notes')->filter('.errand-notes li'));
        self::assertCount(2, $this->client->request('GET', '/zaraka/belezhki')->filter('.errand-notes li'));

        // a cookie that is not ours, or a wrong key, shows nothing
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(ErrandPocket::COOKIE, $answer->getId().'.'.str_repeat('0', 40).'-x.y-'.str_repeat('9', 30), null, '/zaraka', 'localhost'));
        $this->client->request('GET', '/zaraka/belezhki');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.errand-notes');
    }

    public function testALoggedInAuthorFindsTheNotesInTheProfile(): void
    {
        $user = $this->createUser('mila@example.com', ['ROLE_USER']);
        $this->client->loginUser($user);

        // the journal links to the notes, which have a page of their own
        self::assertSame('/zaraka/belezhki', $this->client->request('GET', '/dnevnik')->filter('.journal-filter a')->eq(3)->attr('href'));
        $crawler = $this->client->request('GET', '/zaraka/belezhki');
        self::assertSelectorTextSame('h1', 'Изпълнени заръки');
        self::assertSame('Заръки', $crawler->filter('.journal-filter a[aria-current="page"]')->text());
        self::assertSame('Дневник', $crawler->filter('#site-nav a[aria-current="page"]')->text(), 'A personal page belongs to the journal in the main menu.');
        self::assertSelectorTextContains('.empty-note', 'Още нямаш бележки.');
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $this->submit(['errand[answer]' => 'Бележка, оставена с профил.']);
        self::assertSame([], $this->client->getResponse()->headers->getCookies(), 'The profile keeps it, no cookie is needed.');
        $receipt = $this->client->followRedirect()->getUri();
        self::assertSelectorTextContains('.errand-receipt footer', 'Бележката е записана към профила ти.');
        self::assertSame('/zaraka/belezhki', $this->client->getCrawler()->filter('.errand-receipt .post-back')->attr('href'));
        self::assertSame($user->getId(), $this->answers()[0]->getUser()->getId());

        // a note brought by a program becomes theirs when they open its address
        $this->api(['errand' => 'today', 'answer' => 'Донесена от програма бележка.']);
        $this->client->request('GET', (string) parse_url($this->json()['receipt'], \PHP_URL_PATH));
        self::assertSame($user->getId(), $this->answers()[1]->getUser()->getId());

        $crawler = $this->client->request('GET', '/zaraka/belezhki');
        self::assertCount(2, $crawler->filter('.errand-notes li'));
        self::assertSame($receipt, $crawler->filter('.errand-notes a')->last()->link()->getUri());
        self::assertSelectorTextContains('.errand-excerpt', 'Донесена от програма бележка.');
        self::assertSelectorTextContains('.errand-notes', 'Бележка, оставена с профил.');
        self::assertSelectorNotExists('.errand-notes .errand-asked');

        // their own notes never come back to them, even from another address
        $this->approveAll();
        $this->deliver('Трета бележка със същия профил, от друго място.', '198.51.100.77');
        self::assertSelectorTextContains('.errand-gift', self::FIRST);

        // somebody else who opens the address does not take the note away
        $other = $this->createUser('ivo@example.com', ['ROLE_USER']);
        $this->client->loginUser($other);
        $this->client->request('GET', $receipt);
        self::assertResponseIsSuccessful();
        self::assertSame($user->getId(), $this->answers()[0]->getUser()->getId());

        // notes left before logging in: the browser remembers them, and they move to the profile when "Заръка" is opened
        $this->client->restart();
        $this->client->setServerParameter('HTTP_HOST', 'localhost');
        $this->deliver('Бележка, оставена преди влизане в профила.', '198.51.100.90', approve: false);
        $late = $this->createUser('late@example.com', ['ROLE_USER']);
        $this->client->loginUser($late);
        $this->client->request('GET', self::PAGE);
        self::assertSelectorNotExists('.errand-mine, .errand-notes');
        self::assertSame($late->getId(), $this->answers()[3]->getUser()->getId());
        self::assertCount(1, $this->client->request('GET', '/zaraka/belezhki')->filter('.errand-notes li'));

        // many notes: only in the journal, on pages of twenty
        for ($i = 1; $i <= 24; ++$i) {
            $note = new ErrandAnswer($this->today(), 'Бележка номер '.$i.' от многото.', null, ErrandAnswer::VIA_FORM, null, new \DateTimeImmutable());
            $note->setUser($this->em->getReference(User::class, $late->getId()));
            $this->em->persist($note);
        }
        $this->em->flush();
        $this->client->request('GET', self::PAGE);
        self::assertSelectorNotExists('.errand-mine, .errand-notes, main a[href^="/zaraka/belezhka/"]');
        $crawler = $this->client->request('GET', '/zaraka/belezhki');
        self::assertCount(20, $crawler->filter('.errand-notes li'));
        self::assertSelectorTextContains('.journal-pages', 'Страница 1 от 2');
        self::assertSelectorTextContains('.page-lead', '25 бележки от „Заръка“');
        self::assertCount(5, $this->client->click($crawler->selectLink('По-стари →')->link())->filter('.errand-notes li'));

        // the profile is for the account only
        $this->client->request('GET', '/profil');
        self::assertSelectorNotExists('.errand-notes');

        // deleting the profile leaves the notes, no longer anybody's
        $this->em->remove($this->em->getRepository(User::class)->find($user->getId()));
        $this->em->flush();
        self::assertCount(28, $this->answers());
        self::assertNull($this->answers()[0]->getUser());
    }

    public function testTheSendersAddressIsForgottenAfterAMonth(): void
    {
        $old = new ErrandAnswer($this->today(), 'Бележка отпреди повече от месец.', null, ErrandAnswer::VIA_FORM, str_repeat('a', 64), new \DateTimeImmutable('-31 days'));
        $recent = new ErrandAnswer($this->today(), 'Бележка отпреди по-малко от месец.', null, ErrandAnswer::VIA_FORM, str_repeat('b', 64), new \DateTimeImmutable('-29 days'));
        $this->em->persist($old);
        $this->em->persist($recent);
        $this->em->flush();

        // the cron job of the site (app:post-deploy, every 5 minutes) does the cleaning, whether or not a new note arrives
        $command = static::getContainer()->get(PostDeployCommand::class);
        $command->setApplication(new Application(static::getContainer()->get('kernel')));
        (new Filesystem())->remove($command->flagPath());
        $tester = new CommandTester($command);
        $tester->execute([], ['interactive' => false]);
        self::assertSame('', trim($tester->getDisplay()), 'cron mails any output: there must be none');

        [$old, $recent] = $this->answers();
        self::assertNull($old->getIpHash());
        self::assertSame(str_repeat('b', 64), $recent->getIpHash());

        // nothing left to do the second time
        self::assertSame(0, static::getContainer()->get(ErrandService::class)->forgetOldSenders());
    }
}
