<?php

namespace App\Controller\Admin;

use App\Entity\ErrandAnswer;
use App\Repository\ErrandAnswerRepository;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The notes of "Заръка". They are never public: each goes to one other visitor. This page is the only place
 * where all of them can be read. A new note is handed on only after the administrator has approved it ("Одобри").
 * An offensive one is hidden ("Скрий"): a hidden note is not handed on, and one already handed on disappears
 * from the page of the person who got it.
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/errands', name: 'errands')]
final class ErrandAdminController extends AbstractController
{
    public const PER_PAGE = 50;

    /** Filter in the address => what the notes in it have in common. */
    private const FILTERS = [
        'pending' => ['isApproved' => false, 'isHidden' => false],
        'all' => [],
        'hidden' => ['isHidden' => true],
    ];

    public function __construct(
        private readonly ErrandAnswerRepository $answers,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[AdminRoute('/', name: 'index', options: ['methods' => ['GET']])]
    public function index(Request $request): Response
    {
        $filter = $this->filter($request->query->getString('show'));
        $counts = array_map(fn (array $criteria) => $this->answers->count($criteria), self::FILTERS);
        $pages = max(1, (int) ceil($counts[$filter] / self::PER_PAGE));
        $page = min(max(1, $request->query->getInt('page', 1)), $pages);

        return $this->render('admin/errands/index.html.twig', [
            'answers' => $this->answers->findForAdmin(self::FILTERS[$filter], 'pending' === $filter, $page, self::PER_PAGE),
            'counts' => $counts,
            'filter' => $filter,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** "Одобри": from now on the note can be handed to the next person. */
    #[AdminRoute('/approve', name: 'approve', options: ['methods' => ['POST']])]
    public function approve(Request $request): RedirectResponse
    {
        return $this->change($request, static function (ErrandAnswer $answer): string {
            $answer->setIsApproved(true);

            return 'одобрена';
        });
    }

    /** "Скрий" and "Покажи". */
    #[AdminRoute('/hide', name: 'hide', options: ['methods' => ['POST']])]
    public function hide(Request $request): RedirectResponse
    {
        $hide = $request->request->getBoolean('hide');

        return $this->change($request, static function (ErrandAnswer $answer) use ($hide): string {
            $answer->setIsHidden($hide);

            return $hide ? 'скрита' : 'върната';
        });
    }

    /** @param callable(ErrandAnswer): string $change returns the word for what happened to the note */
    private function change(Request $request, callable $change): RedirectResponse
    {
        $back = $this->redirectToRoute('admin_errands_index', [
            'show' => $this->filter($request->request->getString('show')),
            'page' => max(1, $request->request->getInt('page', 1)),
        ]);

        if (!$this->isCsrfTokenValid('errand-hide', $request->request->getString('_token'))) {
            $this->addFlash('danger', 'Формулярът е изтекъл. Презаредете страницата.');

            return $back;
        }

        $answer = $this->answers->find($request->request->getInt('id'));
        if (!$answer) {
            $this->addFlash('danger', 'Изборът не е валиден. Опитайте отново.');

            return $back;
        }

        $done = $change($answer);
        $this->em->flush();
        $this->addFlash('success', \sprintf('Бележка № %d: %s.', $answer->getId(), $done));

        return $back;
    }

    private function filter(string $filter): string
    {
        return \array_key_exists($filter, self::FILTERS) ? $filter : 'pending';
    }
}
