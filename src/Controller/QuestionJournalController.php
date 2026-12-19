<?php

namespace App\Controller;

use App\Entity\User;
use App\Tarot\Challenge;
use App\Tarot\DailyCard;
use App\Tarot\Readings;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(['bg' => '/dnevnik/vaprosi', 'en' => '/en/journal/questions'], name: 'app_journal_questions')]
final class QuestionJournalController extends AbstractController
{
    private const PER_PAGE = 10;

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, Request $request, Connection $db, Readings $readings, Challenge $challenge): Response
    {
        $filter = " FROM tarot_reading WHERE user_id = ? AND question <> ''";
        $total = (int) $db->fetchOne('SELECT COUNT(*)'.$filter, [$user->getId()]);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('stranitsa', 1)));
        $expanded = $request->query->getString('otvori');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $expanded)) {
            // A timeline link can point to an older question, even past the first ten.
            $newer = (int) $db->fetchOne('SELECT COUNT(*)'.$filter.' AND draw_date > ?', [$user->getId(), $expanded]);
            $page = min($pages, 1 + intdiv($newer, self::PER_PAGE));
        }
        $query = 'SELECT draw_date, card_id, reversed, question, answer, personal_note, rating'.$filter.' ORDER BY draw_date DESC';
        try {
            $entries = $db->fetchAllAssociative($db->getDatabasePlatform()->modifyLimitQuery(
                $query, self::PER_PAGE, ($page - 1) * self::PER_PAGE
            ), [$user->getId()]);
        } catch (InvalidFieldNameException) {
            // The hosting cron adds the note and rating columns shortly after upload.
            $this->addFlash('success', 'Обновяваме „Таро въпроси“. Опитай пак след няколко минути.');

            return $this->redirectToRoute('app_journal');
        }
        foreach ($entries as $i => $entry) {
            $entries[$i]['card'] = $readings->card($entry);
        }

        $ready = $readings->gamesReady();
        $games = $ready ? $challenge->forDays($user->getId(), array_column($entries, 'draw_date')) : [];
        $today = DailyCard::today();

        return $this->render('journal/questions.html.twig', [
            'games' => $games,
            'results' => Challenge::RESULTS,
            'score' => $ready ? $challenge->score($user->getId()) : [],
            'today' => $today,
            'available' => $games && $readings->available($today),
            'maxAttempts' => Readings::MAX_ATTEMPTS,
            'entries' => $entries,
            'page' => $page,
            'pages' => $pages,
            'ratings' => Readings::RATINGS,
            'labels' => Readings::RATINGS + Challenge::labels(),
            'expanded' => $expanded,
            'editNote' => $request->query->getBoolean('belezhka'),
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/{day}/{action}', name: '_change', requirements: ['day' => '\d{4}-\d{2}-\d{2}', 'action' => 'save|note|delete'], methods: ['POST'])]
    public function change(string $day, string $action, #[CurrentUser] User $user, Request $request, Connection $db, Readings $readings, Challenge $challenge): Response
    {
        $id = $user->getId();
        if (!$this->isCsrfTokenValid("question-$id-$day-$action", $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$readings->find($id, $day)) {
            throw $this->createNotFoundException();
        }

        $params = ['stranitsa' => max(1, $request->request->getInt('stranitsa', 1))];
        if ('delete' === $action) {
            $readings->erase($id, $day);
            $this->addFlash('success', 'Въпросът и тълкуването са изтрити.');
        } else {
            if ('save' === $action && $readings->gamesReady() && $challenge->forDays($id, [$day])) {
                return new Response($this->translator->trans('Избери резултат от играта.'), 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
            $note = trim($request->request->getString('note'));
            $rating = $request->request->getString('rating');
            if (mb_strlen($note) > 2000 || ('save' === $action && !isset(Readings::RATINGS[$rating]))
                || ('note' === $action && ('' !== $rating || !$request->request->has('note')))) {
                return new Response($this->translator->trans('Провери оценката и дължината на бележката (до 2000 знака).'), 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
            $params += ['otvori' => $day, '_fragment' => 'question-'.$day];
            $note = '' === $note ? null : $note;
            if ('note' === $action) {
                $db->executeStatement("UPDATE tarot_reading SET personal_note = ?
                    WHERE user_id = ? AND draw_date = ? AND question <> '' AND (rating IS NOT NULL OR personal_note IS NOT NULL)", [$note, $id, $day]);
                $this->addFlash('success', 'Бележката е запазена.');
            } else {
                // A first rating may accompany a new note. Keep any older, independently saved note.
                // The conditional write prevents two tabs from rating the same reading.
                $saved = $db->executeStatement("UPDATE tarot_reading SET personal_note = COALESCE(personal_note, ?), rating = ?
                    WHERE user_id = ? AND draw_date = ? AND question <> '' AND rating IS NULL",
                    [$note, $rating, $id, $day]);
                $this->addFlash('success', $saved ? 'Промените са запазени.' : 'Вече оцени това тълкуване. Оценката и бележката останаха без промяна.');
            }
        }

        return $this->redirectToRoute('app_journal_questions', $params, 303);
    }

    #[Route(['bg' => '/{day}/igra/{action}', 'en' => '/{day}/game/{action}'], name: '_game', requirements: ['day' => '\d{4}-\d{2}-\d{2}', 'action' => 'finish|retry'], methods: ['POST'])]
    public function game(
        string $day, string $action, #[CurrentUser] User $user, Request $request, Readings $readings, Challenge $challenge,
        #[Target('tarot_user.limiter')] RateLimiterFactoryInterface $userLimit,
        #[Target('tarot_ip.limiter')] RateLimiterFactoryInterface $ipLimit,
    ): Response {
        $id = $user->getId();
        if (!$this->isCsrfTokenValid("question-$id-$day-$action", $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$readings->gamesReady() || !$challenge->forDays($id, [$day])) {
            throw $this->createNotFoundException();
        }
        $verdict = 'finish' === $action ? $request->request->getString('verdict') : null;
        $outcome = trim($request->request->getString('outcome'));
        if (mb_strlen($outcome) > 300 || (null !== $verdict && !isset(Challenge::RESULTS[$verdict]))
            || (null === $verdict && ('' !== $outcome || $request->request->has('verdict')))) {
            return new Response($this->translator->trans('Избери кой позна и провери разказа си (до 300 знака).'), 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (!$ipLimit->create($request->getClientIp())->consume()->isAccepted()
            || !$userLimit->create((string) $id)->consume()->isAccepted()) {
            return new Response($this->translator->trans('Изчакай минутка и опитай отново.'), 429, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (!$challenge->finish($id, $day, $verdict, '' === $outcome ? null : $outcome)) {
            $this->addFlash('success', 'Играта остана без промяна.');
        }

        return $this->redirectToRoute('app_journal_questions', ['otvori' => $day, '_fragment' => 'game-'.$day], 303);
    }
}
