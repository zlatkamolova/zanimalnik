<?php

namespace App\Tests\Functional;

use App\Tarot\DailyCard;
use App\Tarot\Oracle;
use App\Tarot\Readings;
use App\Tests\Support\WebDatabaseTestCase;

final class TarotTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->em->getConnection()->executeStatement('DELETE FROM tarot_usage');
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
            self::assertSelectorTextContains('#vrachka', 'Врачката си почива');
        }
        $db = $this->em->getConnection();
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_draw'));
        self::assertSame(156, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_meaning'));
        $this->client->request('POST', '/karta-na-denya/vapros', ['question' => 'Как?']);
        self::assertResponseStatusCodeSame(403);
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
