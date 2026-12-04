<?php

namespace App\Controller;

use App\Entity\ErrandAnswer;
use App\Entity\User;
use App\Errand\ErrandCatalog;
use App\Errand\ErrandPocket;
use App\Errand\ErrandRefused;
use App\Errand\ErrandService;
use App\Form\ErrandAnswerType;
use App\Repository\ErrandAnswerRepository;
use App\Wall\FormStamp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Заръка": a page that is not there to be read. It asks the visitor to do one small thing in the real world
 * and, for what they bring back, hands them the note of the person before them. The notes are never listed anywhere.
 *
 * A program that reads the page for somebody is told, on the page itself, to carry the errand to its person;
 * it brings the answer through /api/bot-speak (App\Controller\Api\BotSpeakController).
 */
final class ErrandController extends AbstractController
{
    /** Under the errand only the latest few of the visitor's notes; all of them are on "Моите бележки". */
    private const NOTES_ON_THE_PAGE = 3;
    private const NOTES_PER_PAGE = 20;

    public function __construct(
        private readonly ErrandService $errands,
        private readonly ErrandPocket $pocket,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** The errand of the day. */
    #[Route('/zaraka', name: 'app_errand', methods: ['GET', 'POST'])]
    public function today(Request $request, FormStamp $stamp): Response
    {
        return $this->errand($this->errands->today(), $request, $stamp);
    }

    /**
     * "Моите бележки": every note of a logged-in author, or the ones this browser remembers.
     * Before the route below, whose pattern its address would match too.
     */
    #[Route('/zaraka/belezhki', name: 'app_errand_notes', methods: ['GET'], priority: 1)]
    public function notes(Request $request): Response
    {
        $author = $this->author();
        // first: this is also what moves the notes left before the login to the account
        $notes = $this->pocket->notes($request, $author, self::NOTES_PER_PAGE, 1);
        $total = $this->pocket->count($request, $author);
        $pages = max(1, (int) ceil($total / self::NOTES_PER_PAGE));
        $page = min(max(1, $request->query->getInt('stranitsa', 1)), $pages);

        $response = $this->render('errand/notes.html.twig', [
            'notes' => 1 === $page ? $notes : $this->pocket->notes($request, $author, self::NOTES_PER_PAGE, $page),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ]);
        // the list holds the keys of this visitor's notes
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    /** One errand by its key: the address a messenger gives its person, good on any later day too. */
    #[Route('/zaraka/{task}', name: 'app_errand_task', requirements: ['task' => ErrandCatalog::KEY_PATTERN], methods: ['GET', 'POST'])]
    public function task(string $task, Request $request, FormStamp $stamp): Response
    {
        if (!ErrandCatalog::has($task)) {
            throw $this->createNotFoundException();
        }

        return $this->errand($task, $request, $stamp);
    }

    /**
     * The author's page: the note they got and whether their own has been read. Opens only with the secret key.
     * Whoever opens it has the key, so the note is remembered for them (ErrandPocket): this is how a note brought
     * by a program reaches its person's profile or browser.
     */
    #[Route('/zaraka/belezhka/{number}/{secret}', name: 'app_errand_receipt', requirements: ['number' => '\d+', 'secret' => '[^/]+'], methods: ['GET'])]
    public function receipt(string $number, string $secret, Request $request, ErrandAnswerRepository $answers, EntityManagerInterface $em): Response
    {
        $answer = $answers->findByNumber($number);
        if (!$answer || !hash_equals($answer->getSecret(), $secret)) {
            throw $this->createNotFoundException();
        }

        // the address holds the secret key: keep the page out of caches, search engines and Referer headers
        $response = $this->render('errand/receipt.html.twig', ['answer' => $answer, 'gift' => $answer->getReadableGift()]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');
        if ($this->pocket->keep($answer, $request, $response, $this->author())) {
            $em->flush();
        }

        return $response;
    }

    private function errand(string $task, Request $request, FormStamp $stamp): Response
    {
        $now = $this->errands->now();
        $form = $this->createForm(ErrandAnswerType::class, ['ts' => $stamp->create($now->getTimestamp())]);
        $form->handleRequest($request);
        $response = new Response();

        if ($form->isSubmitted() && $form->isValid()) {
            if ('' !== trim((string) $form->get('website')->getData())) {
                // a bot filled in the hidden field: it gets what looks like a success
                return $this->redirectToRoute('app_errand', [], Response::HTTP_SEE_OTHER);
            }

            $age = $stamp->age((string) $form->get('ts')->getData(), $now->getTimestamp());
            if (null === $age) {
                $form->addError(new FormError($this->text('error.invalid_request')));
            } elseif ($age < FormStamp::MIN_SECONDS) {
                // sent back within seconds: nobody has been to the window and back
                $form->addError(new FormError($this->text('error.too_fast')));
                $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
                $response->headers->set('Retry-After', (string) (FormStamp::MIN_SECONDS - $age));
            } else {
                try {
                    $answer = $this->errands->deliver($task, ['answer' => $form->get('answer')->getData(), 'name' => $form->get('name')->getData()], ErrandAnswer::VIA_FORM, $request->getClientIp(), $this->author());
                    $receipt = $this->redirectToRoute('app_errand_receipt', ['number' => $answer->getId(), 'secret' => $answer->getSecret()], Response::HTTP_SEE_OTHER);
                    $this->pocket->keep($answer, $request, $receipt, $this->author());

                    return $receipt;
                } catch (ErrandRefused $e) {
                    foreach ($e->fields as $field => $message) {
                        $form->get($field)->addError(new FormError($message));
                    }
                    if (!$e->fields) {
                        $form->addError(new FormError($e->getMessage()));
                    }
                    if (null !== $e->retryAfter) {
                        $response->setStatusCode($e->status);
                        $response->headers->set('Retry-After', (string) $e->retryAfter);
                    }
                }
            }
        }

        $mine = $this->pocket->notes($request, $this->author(), self::NOTES_ON_THE_PAGE);
        if ($mine) {
            // the list holds the keys of this visitor's notes
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $this->render('errand/show.html.twig', [
            'form' => $form,
            'mine' => $mine,
            'task' => $task,
            'is_today' => $task === $this->errands->today(),
            'today' => $now,
        ], $response);
    }

    private function author(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    private function text(string $key): string
    {
        return $this->translator->trans($key, [], 'zaraka');
    }
}
