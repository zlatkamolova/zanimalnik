<?php

namespace App\Controller;

use App\Catalog\QuestCatalog;
use App\Entity\JournalEntry;
use App\Entity\User;
use App\Form\JournalEntryType;
use App\Journal\Timeline;
use App\Repository\CertificateRepository;
use App\Repository\JournalEntryRepository;
use App\Tarot\Challenge;
use App\Tarot\Readings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The visitor's journal. Everything under /dnevnik needs a login (see security.yaml).
 * It is private; a note is shown under its quest only when the owner ticks "Покажи бележката под куеста".
 */
final class JournalController extends AbstractController
{
    private const PER_PAGE = 20;

    #[Route(['bg' => '/dnevnik', 'en' => '/en/journal'], name: 'app_journal', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] User $user, Timeline $timeline): Response
    {
        $data = $timeline->page($user, $request->query->getInt('stranitsa', 1), self::PER_PAGE);

        return $this->render('journal/timeline.html.twig', $data + ['ratings' => Readings::RATINGS + Challenge::labels()],
            new Response(headers: ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex']));
    }

    #[Route(['bg' => '/dnevnik/kuesti', 'en' => '/en/journal/quests'], name: 'app_journal_quests', methods: ['GET'])]
    public function quests(Request $request, #[CurrentUser] User $user, JournalEntryRepository $entries): Response
    {
        $total = $entries->countFor($user);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $request->query->getInt('stranitsa', 1)), $pages);

        return $this->render('journal/index.html.twig', [
            'entries' => $entries->findPage($user, $page, self::PER_PAGE),
            'total' => $total,
            'quest_count' => $entries->countDistinctQuests($user),
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** "Удостоверения": the certificates of the Bureau that this visitor issued while logged in. */
    #[Route(['bg' => '/dnevnik/udostoverenia', 'en' => '/en/journal/certificates'], name: 'app_journal_certificates', methods: ['GET'])]
    public function certificates(Request $request, #[CurrentUser] User $user, CertificateRepository $certificates): Response
    {
        $total = $certificates->count(['user' => $user]);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $request->query->getInt('stranitsa', 1)), $pages);

        return $this->render('journal/certificates.html.twig', [
            'certificates' => $certificates->findByOwner($user, $page, self::PER_PAGE),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    #[Route(['bg' => '/dnevnik/zapis/{slug}', 'en' => '/en/journal/entry/{slug}'], name: 'app_journal_add', requirements: ['slug' => '[a-z0-9-]+'], methods: ['POST'])]
    public function add(string $slug, Request $request, #[CurrentUser] User $user, QuestCatalog $catalog, EntityManagerInterface $em, TranslatorInterface $translator): Response
    {
        $quest = $catalog->findBySlug($slug) ?? throw $this->createNotFoundException('Няма такъв куест.');

        $entry = new JournalEntry($user, $quest);
        $form = $this->createForm(JournalEntryType::class, $entry);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($entry);
            $em->flush();
            $this->addFlash('success', $translator->trans('„%quest%“ е записан в дневника.', [
                '%quest%' => $translator->trans($quest->getTitle(), [], 'content'),
            ]));

            return $this->redirectToRoute('app_journal');
        }

        return $this->render('journal/edit.html.twig', ['entry' => $entry, 'form' => $form, 'delete_form' => null]);
    }

    #[Route(['bg' => '/dnevnik/{id}/redaktsiya', 'en' => '/en/journal/{id}/edit'], name: 'app_journal_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, #[CurrentUser] User $user, JournalEntryRepository $entries, EntityManagerInterface $em): Response
    {
        $entry = $this->own($entries, $id, $user);
        $form = $this->createForm(JournalEntryType::class, $entry);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Записът е променен.');

            return $this->redirectToRoute('app_journal');
        }

        return $this->render('journal/edit.html.twig', [
            'entry' => $entry,
            'form' => $form,
            'delete_form' => $this->deleteForm($id),
        ]);
    }

    #[Route(['bg' => '/dnevnik/{id}/iztrivane', 'en' => '/en/journal/{id}/delete'], name: 'app_journal_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request, #[CurrentUser] User $user, JournalEntryRepository $entries, EntityManagerInterface $em): Response
    {
        $entry = $this->own($entries, $id, $user);
        $form = $this->deleteForm($id);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->remove($entry);
            $em->flush();
            $this->addFlash('success', 'Записът е изтрит.');
        }

        return $this->redirectToRoute('app_journal');
    }

    /** Somebody else's entry does not exist as far as this visitor is concerned. */
    private function own(JournalEntryRepository $entries, int $id, User $user): JournalEntry
    {
        return $entries->findOneBy(['id' => $id, 'user' => $user]) ?? throw $this->createNotFoundException('Няма такъв запис.');
    }

    private function deleteForm(int $id): \Symfony\Component\Form\FormInterface
    {
        return $this->createFormBuilder(null, ['csrf_token_id' => 'submit'])
            ->setAction($this->generateUrl('app_journal_delete', ['id' => $id]))
            ->getForm();
    }
}
