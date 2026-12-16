<?php

namespace App\Tests\Functional;

use App\Entity\Certificate;
use App\Entity\ErrandAnswer;
use App\Entity\JournalEntry;
use App\Entity\Quest;
use App\Entity\User;
use App\Tests\Support\WebDatabaseTestCase;

final class TimelineTest extends WebDatabaseTestCase
{
    private function ask(User $owner, string $day, string $question, string $created): void
    {
        $this->em->getConnection()->insert('tarot_reading', [
            'user_id' => $owner->getId(), 'draw_date' => $day, 'card_id' => 17, 'reversed' => 1,
            'question' => $question, 'answer' => 'Тълкуване', 'model' => 'test',
            'created_at' => $created, 'attempts' => 1, 'rating' => 'meta',
        ]);
    }

    public function testTheFourHistoriesShareDatesAndOnlyTheOwnerSeesTheLinks(): void
    {
        $this->loadFixtures();
        $owner = $this->createUser('owner@example.com', []);
        $other = $this->createUser('other@example.com', []);
        $quest = $this->em->getRepository(Quest::class)->findOneBy(['slug' => 'nekazanoto']);
        foreach ([$owner, $other] as $user) {
            $text = $user === $owner ? 'Моят запис' : 'Чужд запис';
            $this->ask($user, '2025-07-12', $text.' <script>', '2025-07-11 21:35:00');
            $this->ask($user, '2025-07-13', '', '2025-07-13 00:00:00');
            $this->em->persist((new JournalEntry($user, $quest))->setCompletedOn(new \DateTimeImmutable('2025-07-11'))->setNote($text));
            $note = new ErrandAnswer('nebe', $text, null, ErrandAnswer::VIA_FORM, null, new \DateTimeImmutable('2025-07-12 00:20'));
            $note->setUser($user);
            $this->em->persist($note);
            $private = new Certificate('Мила', $text, new \DateTimeImmutable('2025-07-12 00:40'));
            $private->setUser($user);
            $private->setIsHidden(true);
            $this->em->persist($private);
            if ($user === $owner) {
                $ownNote = $note;
                $ownCertificate = $private;
            }
        }
        $this->em->flush();
        $this->client->loginUser($owner);
        $page = $this->client->request('GET', '/dnevnik');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSame(['2025-07-12', '2025-07-11'], $page->filter('.timeline-date time')->each(fn ($time) => $time->attr('datetime')));
        self::assertSame(['certificate', 'tarot', 'errand', 'quest'], $page->filter('.journal-entry')->each(fn ($e) => explode('event-', $e->attr('class'))[1]));
        self::assertSelectorTextContains('.event-tarot', 'Моят запис <script>');
        self::assertSelectorNotExists('.event-tarot script');
        self::assertSelectorTextContains('.event-tarot', 'Мета шок');
        self::assertSelectorTextContains('.event-errand', 'Чака преглед');
        self::assertSame('/zaraka/belezhka/'.$ownNote->getId().'/'.$ownNote->getSecret(), $page->filter('.event-errand a')->attr('href'));
        self::assertSame('/udostoverenie/'.$ownCertificate->getId().'/'.$ownCertificate->getSecret(), $page->filter('.event-certificate a')->attr('href'));
        foreach (['Чужд запис', $note->getSecret(), $private->getSecret()] as $excluded) {
            self::assertStringNotContainsString($excluded, $page->html());
        }
    }

    public function testAnOlderQuestionOpensOnItsOwnPageAndTheQuestFilterCanBeEmpty(): void
    {
        $owner = $this->createUser('older@example.com', []);
        for ($i = 1; $i <= 21; ++$i) {
            $date = sprintf('2025-01-%02d', $i);
            $this->ask($owner, $date, 'Въпрос '.$i, $date.' 10:00:00');
        }
        $this->client->loginUser($owner);
        $page = $this->client->request('GET', '/dnevnik');
        self::assertSelectorNotExists('.empty-note');
        self::assertSelectorCount(20, '.event-tarot');
        $page = $this->client->click($page->selectLink('По-стари')->link());
        self::assertSelectorCount(1, '.event-tarot');
        $this->client->click($page->filter('.event-tarot a')->link());
        self::assertSelectorTextContains('#question-2025-01-01[open]', 'Въпрос 1');
        self::assertSelectorTextContains('.journal-pages', 'Страница 3 от 3');
        $this->client->request('GET', '/dnevnik/kuesti');
        self::assertSelectorTextContains('.empty-note', 'Още нямаш изиграни куестове.');
    }
}
