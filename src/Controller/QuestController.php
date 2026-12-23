<?php

namespace App\Controller;

use App\Catalog\QuestCatalog;
use App\Catalog\QuestFilter;
use App\Catalog\QuestSheets;
use App\Entity\JournalEntry;
use App\Entity\User;
use App\Form\JournalEntryType;
use App\Repository\JournalEntryRepository;
use App\Repository\QuestRepository;
use App\Twig\EditorialText;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class QuestController extends AbstractController
{
    /** All quests with live filters (see App\Twig\Components\QuestBrowser). */
    #[Route(['bg' => '/kuesti', 'en' => '/en/quests'], name: 'app_quests', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('quest/index.html.twig');
    }

    #[Route(['bg' => '/igri-za-razpechatvane', 'en' => '/en/printable-games'], name: 'app_printables', methods: ['GET'])]
    public function printables(Request $request, QuestSheets $sheets, QuestCatalog $catalog, EditorialText $text): Response
    {
        $locale = $request->getLocale();
        $quests = $catalog->find(new QuestFilter());
        $edition = $sheets->edition($locale, array_map(static fn ($quest) => $quest->getSlug(), $quests));

        return $this->render('quest/printables.html.twig', [
            'games' => $sheets->catalogue($locale, $edition, $quests, $text->translate(...)),
            'bookCount' => count($edition),
            'paths' => $catalog->paths(),
        ]);
    }

    #[Route(['bg' => '/kakvo-da-pravya-kogato-mi-e-skuchno', 'en' => '/en/what-to-do-when-bored'], name: 'app_ideas', methods: ['GET'])]
    public function ideas(): Response
    {
        return $this->render('quest/ideas.html.twig');
    }

    #[Route(['bg' => '/igri-za-dvama', 'en' => '/en/games-for-two'], name: 'app_games_for_two', methods: ['GET'])]
    public function gamesForTwo(Request $request, QuestSheets $sheets, QuestRepository $quests): Response
    {
        return $this->render('quest/for_two.html.twig', [
            'edition' => $sheets->edition($request->getLocale(), $quests->publishedSlugs()),
            'games' => QuestSheets::FOR_TWO,
        ]);
    }

    #[Route(['bg' => '/kuest/{slug}', 'en' => '/en/quest/{slug}'], name: 'app_quest', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function show(string $slug, QuestCatalog $catalog, JournalEntryRepository $entries, #[CurrentUser] ?User $user = null): Response
    {
        $quest = $catalog->findBySlug($slug) ?? throw $this->createNotFoundException('Няма такъв куест.');

        // logged-in visitors can write the quest into their journal right here
        $journal = null;
        if ($user) {
            $journal = [
                'form' => $this->createForm(JournalEntryType::class, new JournalEntry($user, $quest), [
                    'action' => $this->generateUrl('app_journal_add', ['slug' => $quest->getSlug()]),
                ])->createView(),
                'count' => $entries->countFor($user, $quest),
                'last' => $entries->findLastFor($user, $quest),
            ];
        }

        return $this->render('quest/show.html.twig', [
            'quest' => $quest,
            'journal' => $journal,
            'for_two' => isset(QuestSheets::FOR_TWO[$slug]),
            'related' => $catalog->related($quest),
            'notes' => $entries->findPublicFor($quest),
        ]);
    }
}
