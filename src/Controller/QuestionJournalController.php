<?php

namespace App\Controller;

use App\Entity\User;
use App\Tarot\Readings;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/dnevnik/vaprosi', name: 'app_journal_questions')]
final class QuestionJournalController extends AbstractController
{
    private const PER_PAGE = 10;

    #[Route('', name: '', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, Request $request, Connection $db, Readings $readings): Response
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

        return $this->render('journal/questions.html.twig', [
            'entries' => $entries,
            'page' => $page,
            'pages' => $pages,
            'ratings' => Readings::RATINGS,
            'expanded' => $expanded,
            'editNote' => $request->query->getBoolean('belezhka'),
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/{day}/{action}', name: '_change', requirements: ['day' => '\d{4}-\d{2}-\d{2}', 'action' => 'save|note|delete'], methods: ['POST'])]
    public function change(string $day, string $action, #[CurrentUser] User $user, Request $request, Connection $db, Readings $readings): Response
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
            $note = trim($request->request->getString('note'));
            $rating = $request->request->getString('rating');
            if (mb_strlen($note) > 2000 || ('save' === $action && !isset(Readings::RATINGS[$rating]))
                || ('note' === $action && ('' !== $rating || !$request->request->has('note')))) {
                return new Response('Провери оценката и дължината на бележката (до 2000 знака).', 422);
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
}
