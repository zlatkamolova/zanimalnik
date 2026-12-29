<?php

namespace App\Controller;

use App\Entity\Wall;
use App\Entity\WallComment;
use App\Repository\WallCommentRepository;
use App\Repository\WallRepository;
use App\Wall\FormStamp;
use App\Wall\PostText;
use App\Wall\WallCommentException;
use App\Wall\WallCommentService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The blog: posts with public comments, with their own templates (templates/wall/) and nothing
 * of the site's layout — a list of posts (/blog) and a page per post (/blog/2026/11/27/slug/).
 * Every address of the blog starts with /blog, so one rule on the hosting covers them all, whatever the year. Comments are saved by WallCommentService,
 * the same one POST /api/bot-speak uses.
 */
#[Route(defaults: ['_blog' => true])]
final class WallController extends AbstractController
{
    private const DATE = ['year' => '\d{4}', 'month' => '\d{2}', 'day' => '\d{2}', 'slug' => '[a-z0-9-]+'];
    private const INVALID_REQUEST = 'Невалидна заявка.';
    private const RECENT_POSTS = 5;

    /** field of the service => label in the form */
    private const LABELS = ['message' => 'Коментар', 'name' => 'Име', 'os' => 'Операционна система', 'reply_to_id' => 'Отговор'];

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly WallRepository $walls,
        private readonly WallCommentRepository $comments,
        private readonly FormStamp $stamp,
        private readonly PostText $text,
        private readonly ClockInterface $clock,
        #[Autowire('%app.default_wall%')] private readonly string $defaultWall,
    ) {
    }

    /** The public archive is accessible by direct URL, outside the main navigation. */
    #[Route(['bg' => '/blog', 'en' => '/en/blog'], name: 'app_blog', methods: ['GET'])]
    public function blog(): Response
    {
        $posts = $this->walls->findVisibleNewestFirst();

        $excerpts = [];
        foreach ($posts as $post) {
            $excerpts[$post->getId()] = $this->text->excerpt($post);
        }

        $latest = [];
        $pages = [];
        foreach ($this->comments->findLatestVisibleAnywhere(4) as $comment) {
            $wall = $comment->getWall();
            $pages[$wall->getId()] ??= $this->comments->threadPages($wall);
            $latest[] = ['comment' => $comment, 'url' => $this->commentUrl($comment, $pages[$wall->getId()])];
        }

        return $this->render('wall/index.html.twig', [
            'posts' => $posts,
            'excerpts' => $excerpts,
            'comment_counts' => $this->comments->countVisibleByWall(),
            'latest' => $latest,
        ]);
    }

    /**
     * Where posts lived before everything of the blog moved under /blog: /2026/11/27/slug/.
     * Links that were already given out keep working.
     */
    #[Route('/{year}/{month}/{day}/{slug}/', name: 'app_wall_old', requirements: self::DATE, methods: ['GET'])]
    public function oldAddress(string $year, string $month, string $day, string $slug, Request $request): Response
    {
        $wall = $this->wall($year, $month, $day, $slug);

        // ?cpage= and ?replytocom= travel along
        return $this->redirectToRoute('app_wall', $wall->getRouteParams() + $request->query->all(), Response::HTTP_MOVED_PERMANENTLY);
    }

    /** The address people guess or retype without the date: /blog/slug leads to the post. */
    #[Route(['bg' => '/blog/{slug}', 'en' => '/en/blog/{slug}'], name: 'app_wall_short', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function shortAddress(string $slug): Response
    {
        $wall = $this->walls->findVisibleBySlug($slug) ?? throw $this->createNotFoundException();

        return $this->redirectToRoute('app_wall', $wall->getRouteParams(), Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route(['bg' => '/blog/{year}/{month}/{day}/{slug}/', 'en' => '/en/blog/{year}/{month}/{day}/{slug}/'], name: 'app_wall', requirements: self::DATE, methods: ['GET'])]
    public function show(string $year, string $month, string $day, string $slug, Request $request): Response
    {
        $wall = $this->wall($year, $month, $day, $slug);

        $pages = $this->comments->threadPages($wall);
        $pageCount = max(1, \count($pages));
        $page = $request->query->getInt('cpage', $pageCount);
        if ($page < 1 || $page > $pageCount) {
            throw $this->createNotFoundException();
        }

        $threads = $pages[$page - 1] ?? [];
        $ids = [];
        foreach ($threads as $thread) {
            array_push($ids, $thread['comment'], ...$thread['replies']);
        }

        $replyTo = $request->query->getInt('replytocom');

        $apiEnabled = $this->walls->offersApi($wall);
        $latest = $this->comments->findLatestVisible($wall, 1)[0] ?? null;
        $others = array_filter($this->walls->findVisibleNewestFirst(self::RECENT_POSTS + 1), static fn (Wall $post) => $post !== $wall);

        return $this->render('wall/show.html.twig', [
            'wall' => $wall,
            'recent_posts' => \array_slice($others, 0, self::RECENT_POSTS),
            'excerpt' => $this->text->excerpt($wall),
            'body' => $this->text->body($wall, $apiEnabled && $wall->isOpen()),
            'api_enabled' => $apiEnabled,
            // /api/bot-speak writes to the first post unless told otherwise, so every other post names itself
            'api_post_id' => $wall->getSlug() === $this->defaultWall ? null : $wall->getId(),
            'threads' => $threads,
            'comments' => $this->comments->findByIds($ids),
            'comment_count' => $this->comments->countVisible($wall),
            'page' => $page,
            'page_count' => $pageCount,
            'reply_to' => $replyTo > 0 ? $this->comments->findVisible($wall, $replyTo) : null,
            'latest_url' => $latest ? $this->commentUrl($latest, $pages) : null,
            'stamp' => $this->stamp->create($this->clock->now()->getTimestamp()),
        ]);
    }

    #[Route(['bg' => '/blog/{year}/{month}/{day}/{slug}/', 'en' => '/en/blog/{year}/{month}/{day}/{slug}/'], name: 'app_wall_comment', requirements: self::DATE, methods: ['POST'])]
    public function comment(string $year, string $month, string $day, string $slug, Request $request, WallCommentService $service): Response
    {
        $wall = $this->wall($year, $month, $day, $slug);
        $form = $request->request;
        $replyTo = $form->getString('comment_parent');
        $back = $this->generateUrl('app_wall', $wall->getRouteParams() + (ctype_digit($replyTo) && $replyTo > 0 ? ['replytocom' => $replyTo] : [])).'#respond';

        if (!$this->isCsrfTokenValid('submit', $form->getString('_token'))) {
            return $this->error(403, self::INVALID_REQUEST, $back);
        }

        // a field people never see; whoever fills it in gets what looks like a success
        if ('' !== trim($form->getString('url'))) {
            return $this->redirect($this->generateUrl('app_wall', $wall->getRouteParams()).'#comments', Response::HTTP_SEE_OTHER);
        }

        $age = $this->stamp->age($form->getString('ts'), $this->clock->now()->getTimestamp());
        if (null === $age) {
            return $this->error(422, self::INVALID_REQUEST, $back);
        }
        if ($age < FormStamp::MIN_SECONDS) {
            return $this->error(429, WallCommentService::TOO_FAST, $back, retryAfter: FormStamp::MIN_SECONDS - $age);
        }

        try {
            $comment = $service->post(
                $wall,
                ['name' => $form->getString('author'), 'message' => $form->getString('comment'), 'os' => $form->getString('os'), 'reply_to_id' => $replyTo],
                WallComment::VIA_FORM,
                $request->getClientIp(),
                $request->headers->get('User-Agent'),
                $this->isGranted('ROLE_ADMIN'),
            );
        } catch (WallCommentException $e) {
            return $this->error($e->status, $e->getMessage(), $back, $e->fields, $e->retryAfter);
        }

        return $this->redirect($this->commentUrl($comment), Response::HTTP_SEE_OTHER);
    }

    /** "Скрий" and "Скрий всички от този подател" next to a comment. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route(['bg' => '/blog/{slug}/skrivane/{id}', 'en' => '/en/blog/{slug}/hide/{id}'], name: 'app_wall_hide', requirements: ['slug' => '[a-z0-9-]+', 'id' => '\d+'], methods: ['POST'])]
    public function hide(string $slug, int $id, Request $request, EntityManagerInterface $em): Response
    {
        $wall = $this->walls->findVisibleBySlug($slug) ?? throw $this->createNotFoundException();
        $comment = $this->comments->findOneBy(['id' => $id, 'wall' => $wall]) ?? throw $this->createNotFoundException();
        $this->checkToken($request);

        if ($request->request->getBoolean('all')) {
            $this->comments->hideAllBySender($wall, $comment->getIpHash());
        } else {
            $comment->setIsHidden(true);
            $em->flush();
        }

        return $this->redirect($this->generateUrl('app_wall', $wall->getRouteParams()).'#comments', Response::HTTP_SEE_OTHER);
    }

    /** Explicit state so that submitting an old tab twice never reopens a topic. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route(['bg' => '/blog/{slug}/zatvaryane', 'en' => '/en/blog/{slug}/close'], name: 'app_wall_toggle', requirements: ['slug' => '[a-z0-9-]+'], methods: ['POST'])]
    public function toggle(string $slug, Request $request, EntityManagerInterface $em): Response
    {
        $wall = $this->walls->findVisibleBySlug($slug) ?? throw $this->createNotFoundException();
        $this->checkToken($request);

        $open = $request->request->getString('open');
        if (!\in_array($open, ['0', '1'], true)) {
            throw new BadRequestHttpException(self::INVALID_REQUEST);
        }
        $wall->setIsOpen('1' === $open);
        $em->flush();

        return $this->redirect($this->generateUrl('app_wall', $wall->getRouteParams()).'#topic-controls', Response::HTTP_SEE_OTHER);
    }

    /** The address has to carry the wall's own publishing date; any other date does not exist. */
    private function wall(string $year, string $month, string $day, string $slug): Wall
    {
        $wall = $this->walls->findVisibleBySlug($slug);
        if (!$wall || $wall->getRouteParams() !== ['year' => $year, 'month' => $month, 'day' => $day, 'slug' => $slug]) {
            throw $this->createNotFoundException();
        }

        return $wall;
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException(self::INVALID_REQUEST);
        }
    }

    /**
     * The page of comments on which the comment is shown, with its anchor.
     *
     * @param list<list<array{comment: int, replies: list<int>}>>|null $pages
     */
    private function commentUrl(WallComment $comment, ?array $pages = null): string
    {
        $wall = $comment->getWall();
        $root = ($comment->getParent() ?? $comment)->getId();
        $pages ??= $this->comments->threadPages($wall);

        $params = $wall->getRouteParams();
        foreach ($pages as $i => $threads) {
            if ($i < \count($pages) - 1 && \in_array($root, array_column($threads, 'comment'), true)) {
                $params['cpage'] = $i + 1;
            }
        }

        return $this->generateUrl('app_wall', $params).'#comment-'.$comment->getId();
    }

    /**
     * A bare page with the text and a link back.
     *
     * @param array<string, string> $fields
     */
    private function error(int $status, string $message, string $back, array $fields = [], ?int $retryAfter = null): Response
    {
        $lines = [];
        foreach ($fields as $field => $text) {
            $lines[] = $this->translator->trans(self::LABELS[$field] ?? $field).': '.$this->translator->trans($text);
        }

        $response = $this->render('wall/error.html.twig', ['message' => $message, 'lines' => $lines, 'back' => $back], new Response(status: $status));
        if (null !== $retryAfter) {
            $response->headers->set('Retry-After', (string) $retryAfter);
        }

        return $response;
    }
}
