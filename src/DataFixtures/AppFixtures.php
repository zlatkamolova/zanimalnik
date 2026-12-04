<?php

namespace App\DataFixtures;

use App\Entity\ErrandAnswer;
use App\Errand\ErrandCatalog;
use App\Seed\ContentSeeder;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Local example data (`make db`): the same content production gets on its first deploy
 * (see App\Seed\ExampleContent), plus one draft to check that drafts stay hidden,
 * plus a few notes waiting in "Заръка", so that the exchange can be tried from one computer.
 */
final class AppFixtures extends Fixture
{
    /**
     * Never seeded on the live site: there every note is written by a visitor.
     * [answer, how many errands before today's it answers]
     */
    private const WAITING_NOTES = [
        ['Примерна бележка: най-далечното нещо е комин с щъркелово гнездо, празно до пролетта.', 0],
        ['Примерна бележка: хладилникът бръмчи, но под него се чува как тиктака часовникът в другата стая.', 1],
        ['Примерна бележка: билет за влак от миналото лято. Нося го, защото още не съм разказал за това пътуване.', 2],
    ];

    public function __construct(private readonly ContentSeeder $seeder)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $this->seeder->seed(withDraft: true);

        $now = new \DateTimeImmutable();
        foreach (self::WAITING_NOTES as $i => [$answer, $daysAgo]) {
            $then = $now->modify('-'.$daysAgo.' days');
            // approved and from no address, so every visitor may receive these
            $note = new ErrandAnswer(ErrandCatalog::forDate($then), $answer, 'Примерен човек', ErrandAnswer::VIA_FORM, null, $then);
            $note->setIsApproved(true);
            $manager->persist($note);
        }
        $manager->flush();
    }
}
