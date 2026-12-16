<?php

namespace App\Tests\Functional;

use App\Tarot\Oracle;
use App\Tests\Support\WebDatabaseTestCase;

final class QuestionJournalTest extends WebDatabaseTestCase
{
    private const HISTORY = '/dnevnik/vaprosi';
    private const ASK = '/karta-na-denya/vapros';

    protected function setUp(): void
    {
        parent::setUp();
        $this->em->getConnection()->executeStatement('DELETE FROM tarot_guest_reading');
        $this->em->getConnection()->executeStatement('DELETE FROM tarot_usage');
    }

    private function add(int $user, string $date, string $question): void
    {
        $this->em->getConnection()->insert('tarot_reading', [
            'user_id' => $user, 'draw_date' => $date, 'card_id' => 17, 'reversed' => 1,
            'question' => $question, 'answer' => 'Стара подсказка', 'model' => 'test',
            'created_at' => $date, 'attempts' => 1,
        ]);
    }

    public function testJournalStaysAvailableWhileTheHostingCronIsPending(): void
    {
        $this->client->loginUser($this->createUser('waiting@example.org', []));
        $db = $this->em->getConnection();
        $db->executeStatement('CREATE TEMPORARY TABLE pre_migration LIKE tarot_reading');
        $db->executeStatement('ALTER TABLE pre_migration DROP COLUMN rating, DROP COLUMN personal_note, RENAME TO tarot_reading');
        try {
            $this->client->request('GET', self::HISTORY);
            self::assertResponseRedirects('/dnevnik');
        } finally {
            $db->executeStatement('DROP TEMPORARY TABLE tarot_reading');
        }
    }

    public function testHistoryDatesLinksAndPrivacy(): void
    {
        $this->client->request('GET', self::HISTORY);
        self::assertResponseRedirects('/vhod');
        $owner = $this->createUser('owner@example.org', []);
        $other = $this->createUser('another@example.org', []);
        $this->add($other->getId(), '2025-01-11', 'Чужд въпрос');
        for ($i = 1; $i <= 11; ++$i) {
            $this->add($owner->getId(), sprintf('2025-01-%02d', $i), 'Въпрос '.$i);
        }
        $this->client->loginUser($owner);
        $page = $this->client->request('GET', self::HISTORY);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSelectorCount(10, '.reading-entry');
        self::assertSelectorTextContains('.reading-entry[open] summary', 'Въпрос 11');
        self::assertSelectorTextContains('.reading-entry[open] summary', 'Звездата · обърната');
        self::assertSelectorTextNotContains('main', 'Чужд въпрос');
        $this->client->request('POST', self::HISTORY.'/2025-01-11/delete');
        self::assertResponseStatusCodeSame(403);
        $this->client->click($page->selectLink('По-стари')->link());
        self::assertSelectorCount(1, '.reading-entry');
        self::assertSelectorTextContains('.reading-entry > summary', 'Въпрос 1');
    }

    public function testOnlyTheFirstRatingIsSavedAndNotesRemainEditable(): void
    {
        $owner = $this->createUser('rating@example.org', []);
        $this->add($owner->getId(), '2025-01-11', 'Как да празнувам?');
        $this->client->loginUser($owner);
        $page = $this->client->request('GET', self::HISTORY);
        self::assertSelectorCount(4, 'input[name="rating"][required]');
        self::assertSelectorTextContains('fieldset', 'Оценяваш само веднъж.');
        self::assertSelectorNotExists('.reading-reflection');
        $this->client->submit($page->selectButton('Запази')->form(['note' => 'Без оценка']));
        self::assertResponseStatusCodeSame(422);

        $stale = $page->selectButton('Запази')->form(['rating' => 'no', 'note' => 'Друг отговор']);
        $this->client->submit($page->selectButton('Запази')->form([
            'rating' => 'yes', 'note' => 'Празнувах с приятели.',
        ]));
        $this->client->followRedirect();
        self::assertSelectorNotExists('input[name="rating"], textarea');
        self::assertSelectorTextContains('.reading-byline', 'Плашещо точно!');
        self::assertSelectorTextSame('.reading-entry > summary + .reading-reflection .reading-note', 'Празнувах с приятели.');
        self::assertSelectorTextContains('.reading-preview', 'Празнувах с приятели.');

        $this->client->submit($stale);
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Вече оцени това тълкуване.');
        self::assertSelectorTextContains('.reading-byline', 'Плашещо точно!');
        self::assertSelectorTextSame('.reading-note', 'Празнувах с приятели.');

        $page = $this->client->click($page->selectLink('Редактирай')->link());
        self::assertSelectorTextSame('textarea', 'Празнувах с приятели.');
        self::assertSelectorNotExists('input[name="rating"]');
        $page = $this->client->click($page->selectLink('Отказ')->link());
        self::assertSelectorNotExists('textarea');
        $page = $this->client->click($page->selectLink('Редактирай')->link());
        $form = $page->selectButton('Запази бележката')->form(['note' => 'Нова бележка']);
        $this->client->request('POST', $form->getUri(), $form->getValues() + ['rating' => 'no']);
        self::assertResponseStatusCodeSame(422);
        $this->client->submit($form);
        $page = $this->client->followRedirect();
        self::assertSelectorTextSame('.reading-note', 'Нова бележка');
        self::assertSelectorTextContains('.reading-byline', 'Плашещо точно!');
        self::assertSelectorNotExists('input[name="rating"], textarea');

        $page = $this->client->click($page->selectLink('Редактирай')->link());
        $this->client->submit($page->selectButton('Запази бележката')->form(['note' => '']));
        $page = $this->client->followRedirect();
        self::assertSelectorNotExists('.reading-note, textarea');
        self::assertSelectorTextContains('.reading-byline', 'Плашещо точно!');
        $page = $this->client->click($page->selectLink('Добави бележка')->link());
        $this->client->submit($page->selectButton('Запази бележката')->form(['note' => '0']));
        $this->client->followRedirect();
        self::assertSelectorTextSame('.reading-note', '0');
    }

    public function testRatingDoesNotReplaceAnOlderStandaloneNote(): void
    {
        $owner = $this->createUser('legacy@example.org', []);
        $this->add($owner->getId(), '2025-01-11', 'Ами сега?');
        $this->em->getConnection()->update('tarot_reading', ['personal_note' => 'Стара бележка'], ['user_id' => $owner->getId()]);
        $this->client->loginUser($owner);
        $page = $this->client->request('GET', self::HISTORY);
        self::assertSelectorTextSame('.reading-note', 'Стара бележка');
        self::assertSelectorNotExists('textarea');
        $this->client->submit($page->selectButton('Запази оценката')->form(['rating' => 'partly']));
        $this->client->followRedirect();
        self::assertSelectorTextSame('.reading-note', 'Стара бележка');
        self::assertSelectorTextContains('.reading-byline', 'Има нещо вярно.');
        self::assertSelectorNotExists('textarea, input[name="rating"]');
    }

    public function testGuestTransfersOnlyTheQuestionAndCanReviewAndDeleteIt(): void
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

                return ['answer' => 'Малка подсказка', 'tokens' => 32];
            }
        };
        static::getContainer()->set(Oracle::class, $oracle);
        $db = $this->em->getConnection();
        $this->client->request('GET', '/karta-na-denya');
        $page = $this->client->request('GET', self::ASK);
        $this->client->submit($page->selectButton('Изтегли карта')->form(['question' => 'Как да празнувам?']));
        $page = $this->client->followRedirect();
        $card = $page->filter('#vrachka img')->attr('src');
        $register = $this->client->click($page->selectLink('Запази в дневника')->link());
        $form = $register->selectButton('Създай профил и запази въпроса')->form([
            'registration[email]' => 'archive@example.org',
            'registration[plainPassword]' => 'test-password-123',
            'registration[agree]' => true,
        ]);
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseRedirects(self::HISTORY);
        $page = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.reading-entry > summary', 'Как да празнувам?');
        self::assertSelectorTextContains('.scroll-sheet', 'Малка подсказка');
        self::assertSame($card, $page->filter('.reading-entry img')->attr('src'));
        self::assertSame('', $db->fetchOne('SELECT question FROM tarot_guest_reading'));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM tarot_draw'));
        self::assertSelectorTextContains('.reading-meta', 'Нищо не позна. Всичко се случи.');
        self::assertSelectorTextContains('.reading-meta', 'преосмислих нишките, от които е изтъкана реалността.');
        self::assertSelectorTextNotContains('.reading-ratings', 'Още чакам');
        self::assertSelectorCount(4, 'input[name="rating"]');
        $this->client->submit($page->selectButton('Запази')->form([
            'rating' => 'meta', 'note' => '<b>Познала е!</b>',
        ]));
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.reading-entry > summary', '🌀 Мета шок.');
        self::assertSelectorTextSame('.reading-note', '<b>Познала е!</b>');
        self::assertSelectorNotExists('.reading-note b, textarea');
        self::assertSelectorNotExists('input[name="rating"]');
        $this->client->submit($page->selectButton('Да, изтрий завинаги')->form());
        $this->client->followRedirect();
        self::assertSelectorNotExists('.reading-entry');
        self::assertSame('', $db->fetchOne('SELECT question FROM tarot_reading'));
        self::assertNull($db->fetchOne('SELECT personal_note FROM tarot_reading'));
        self::assertNull($db->fetchOne('SELECT answer FROM tarot_reading'));
        self::assertNull($db->fetchOne('SELECT rating FROM tarot_reading'));
        $this->client->request('GET', self::ASK);
        self::assertSelectorNotExists('#question');
        self::assertSelectorTextContains('#vrachka', 'Вече зададе въпроса си за днес');
        self::assertSame(1, $oracle->calls);
    }
}
