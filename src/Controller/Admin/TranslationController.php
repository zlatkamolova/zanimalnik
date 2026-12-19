<?php

namespace App\Controller\Admin;

use App\Translation\EnglishCatalogue;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/translations', name: 'translations')]
final class TranslationController extends AbstractController
{
    private const PAGE_SIZE = 15;

    #[AdminRoute('/', name: 'index', options: ['methods' => ['GET', 'POST']])]
    public function index(Request $request, EnglishCatalogue $catalogue): Response
    {
        $group = $request->query->getString('group');
        $status = $request->query->getString('status');
        $q = trim($request->query->getString('q'));
        $page = max(1, $request->query->getInt('page', 1));
        $entries = $catalogue->entries();
        $error = $editing = null;
        if ($request->isMethod('POST')) {
            $editing = $request->request->getString('id');
            if (!$this->isCsrfTokenValid('translate-'.$editing, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $entry = $entries[$editing] ?? throw $this->createNotFoundException();
            $value = trim($request->request->getString('english'));
            if (mb_strlen($value) > 60000) {
                $error = 'Преводът е твърде дълъг.';
            } elseif ('' !== $value && EnglishCatalogue::placeholders($entry['original']) !== EnglishCatalogue::placeholders($value)) {
                $error = 'Запази всички променливи от оригинала, включително скобите или знаците %.';
            } else {
                $catalogue->save($editing, $entry, $value);
                $this->addFlash('success', $value ? 'Преводът е записан.' : 'Възстановен е стандартният текст.');

                return $this->redirectToRoute('admin_translations_index', compact('group', 'status', 'q', 'page') + ['_fragment' => 't-'.$editing], 303);
            }
        }
        $filtered = [];
        $missing = $total = 0;
        foreach ($entries as $id => $entry) {
            if (('' !== $group && $group !== $entry['group'])
                || ('' !== $q && false === mb_stripos($entry['original']."\n".$entry['value'], $q))) {
                continue;
            }
            ++$total;
            $empty = '' === $entry['value'];
            $missing += (int) $empty;
            if (('missing' === $status && !$empty) || ('custom' === $status && !$entry['custom'])) {
                continue;
            }
            $filtered[$id] = $entry;
        }
        $pages = max(1, (int) ceil(count($filtered) / self::PAGE_SIZE));
        $page = min($pages, $page);

        return $this->render('admin/translations/index.html.twig', compact('group', 'status', 'q', 'page', 'pages', 'total', 'missing', 'error', 'editing') + [
            'groups' => EnglishCatalogue::GROUPS,
            'entries' => array_slice($filtered, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE, true),
        ], $error ? new Response(status: 422) : null);
    }
}
