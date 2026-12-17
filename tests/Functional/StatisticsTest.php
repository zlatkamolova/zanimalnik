<?php

namespace App\Tests\Functional;

use App\Certificate\CertificateIssuer;
use App\Entity\ErrandAnswer;
use App\Entity\JournalEntry;
use App\Entity\Quest;
use App\Entity\User;
use App\Statistics\ActivityReport;
use App\Tarot\DailyCard;
use App\Tarot\GuestPass;
use App\Tarot\Oracle;
use App\Tarot\Readings;
use App\Tests\Support\WebDatabaseTestCase;
use Symfony\Component\Clock\MockClock;

final class StatisticsTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->em->getConnection();
        $db->executeStatement('DELETE FROM tarot_usage');
        $db->executeStatement('DELETE FROM tarot_guest_reading');
    }

    public function testDashboardCountsActionsOnceAndDoesNotShowPrivateData(): void
    {
        $this->loadFixtures();
        $db = $this->em->getConnection();
        $db->executeStatement('DELETE FROM errand_answers');
        $admin = $this->createUser('admin@example.org', [User::ROLE_ADMIN]);
        $user = $this->createUser('private@example.org', []);
        $other = $this->createUser('other@example.org', []);
        $now = new \DateTimeImmutable('today');
        $quest = $this->em->getRepository(Quest::class)->findOneBy(['isPublished' => true]);
        $this->em->persist((new JournalEntry($user, $quest))->setNote('Тайна в дневника'));
        $this->em->persist(new JournalEntry($user, $quest));
        static::getContainer()->get(CertificateIssuer::class)->issue('Подпис', 'Примерен подвиг', owner: $other);
        $seed = new ErrandAnswer('voda', 'Служебна бележка', 'Занималник', 'form', null, $now);
        $this->em->persist($seed);
        $note = new ErrandAnswer('nebe', 'Лична заръка', null, 'form', null, $now->modify('-1 day'));
        $note->setUser($user);
        $this->em->persist($note);
        $this->em->flush();
        $db->update('errand_answers', ['given_at' => $now->format('Y-m-d')], ['id' => $seed->getId()]);
        $key = ['draw_date' => $now->format('Y-m-d'), 'user_id' => $other->getId()];
        $row = ['question' => 'Личен въпрос', 'answer' => 'Личен отговор', 'card_id' => 1,
            'reversed' => 0, 'model' => 'test', 'attempts' => 1, 'created_at' => $now->format('Y-m-d')];
        $db->insert('tarot_reading', $key + $row + ['rating' => 'game_meta']);
        $db->insert('tarot_followup', $key + ['guess' => 'Моя прогноза', 'outcome' => 'Какво се случи']);
        $db->insert('tarot_reading', ['user_id' => $user->getId(), 'rating' => 'meta'] + $key + $row);

        $data = static::getContainer()->get(ActivityReport::class)->build(7);
        self::assertSame(2, $data['totals']['registrations']);
        self::assertSame(2, $data['totals']['quests']);
        self::assertSame(1, $data['totals']['errands']);
        self::assertSame(1, $data['given']);
        self::assertSame(1, $data['totals']['certificates']);
        self::assertSame(2, $data['saved']);
        self::assertSame(2, (int) $data['people']['active']);
        self::assertSame(1, (int) $data['people']['returning_users']);
        self::assertSame(['meta' => 1], $data['ordinary']);
        self::assertSame(['game_meta' => 1], $data['games']);
        self::assertSame(1, $data['played']);
        self::assertSame(1, $data['finished']);
        self::assertSame(2, (int) $data['top'][0]['n']);
        self::assertSame(2, array_sum(array_column($data['paths'], 'n')));

        $this->client->loginUser($admin);
        foreach ([7, 30, 90, 999] as $days) {
            $page = $this->client->request('GET', '/admin/statistics?days='.$days.'&metric=quests');
            self::assertResponseIsSuccessful();
            self::assertSelectorCount(999 === $days ? 7 : $days, '.stats-table tbody tr');
            self::assertSelectorTextContains('.stats-chart h2', 'Куестове по дни');
            self::assertSelectorTextContains('.stats-top', $quest->getTitle());
            self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
            foreach (['private@example.org', 'Тайна в дневника', 'Примерен подвиг', 'Лична заръка', 'Личен въпрос', 'Личен отговор', 'Моя прогноза', 'Какво се случи'] as $private) {
                self::assertStringNotContainsString($private, $page->filter('.stats')->text());
            }
        }
    }

    public function testCalendarUsesSofiaAndSeparatesUnmeasuredDaysFromZero(): void
    {
        $db = $this->em->getConnection();
        $db->insert('tarot_usage', ['draw_date' => '2030-10-20', 'requests' => 3, 'tokens' => 42]);
        $db->insert('tarot_usage', ['draw_date' => '2030-10-21', 'requests' => 2, 'tokens' => 20]);
        $db->insert('tarot_usage', ['draw_date' => '2030-10-28', 'requests' => 10]);
        $report = new ActivityReport($db, new MockClock('2030-10-27 21:30:00 UTC'));
        $data = $report->build(7);
        self::assertSame('2030-10-27', array_key_last($data['series']));
        self::assertSame('2030-10-21', array_key_first($data['series']));
        self::assertSame(2, $data['totals']['requests']);
        self::assertSame(0, $data['series']['2030-10-27']['questions']);
        self::assertSame(20, $data['usage']['tokens']);
        self::assertSame(5, $report->build(30)['totals']['requests']);
        $earlier = (new ActivityReport($db, new MockClock('2020-01-02')))->build(7);
        self::assertNull($earlier['totals']['questions']);
    }

    public function testSavingAGuestQuestionDoesNotCountItAgainOrKeepTheText(): void
    {
        $oracle = new class('', 'fake') extends Oracle {
            public function enabled(): bool
            {
                return true;
            }

            public function ask(array $card, string $question): array
            {
                return ['answer' => 'Текст', 'tokens' => 30, 'input_tokens' => 20, 'output_tokens' => 10];
            }
        };
        $db = $this->em->getConnection();
        $reader = new Readings($db, $oracle, 6, __DIR__);
        $id = $this->createUser('save@example.org', [])->getId();
        $day = DailyCard::today();
        $guest = new GuestPass('demo', '192.0.2.10', $day, 'test');
        $reader->submit($guest, $day, 'Текст?');
        self::assertTrue($reader->transfer($guest, $id, $day));
        $reader->erase($id, $day);
        $data = static::getContainer()->get(ActivityReport::class)->build(7);
        self::assertSame(1, $data['totals']['questions']);
        self::assertSame(0, $data['saved']);
        self::assertSame(1, $data['usage']['guest_questions']);
        self::assertSame(0, $data['usage']['member_questions']);
        self::assertSame(20, $data['usage']['input_tokens']);
        self::assertSame(10, $data['usage']['output_tokens']);
        self::assertSame(0, (int) $data['people']['active']);
    }
}
