<?php

namespace App\Controller\Api;

use App\Entity\ErrandAnswer;
use App\Entity\Wall;
use App\Entity\WallComment;
use App\Errand\ErrandCatalog;
use App\Errand\ErrandRefused;
use App\Errand\ErrandService;
use App\Repository\WallCommentRepository;
use App\Repository\WallRepository;
use App\Wall\BlogVisibility;
use App\Wall\WallCommentException;
use App\Wall\WallCommentService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * JSON API of the blog's public comments. No session, no cookies, no CORS headers.
 * One address for every post: "post_id" (the number of the post) in the JSON of a POST or in the
 * query of a GET says which one; "wall" with the slug of the post does the same. Without either
 * the comment goes to the first post (app.default_wall), as it always has.
 * Comments are saved by WallCommentService, the same one the form uses.
 *
 * The same address also carries errands ("Заръка", App\Errand\ErrandService), because it is the one address the
 * hosting lets programs reach: "errand" in the query of a GET hands a program the errand for its person, and
 * "errand" in the JSON of a POST brings the person's answer and returns the note waiting for them.
 */
#[AsController]
final class BotSpeakController
{
    /** Room for the longest comment even when every Cyrillic letter is sent as \uXXXX (6 bytes each), as many JSON libraries do. */
    public const MAX_BODY = 16384;
    private const LIST_SIZE = 100;
    private const NO_SUCH_POST = 'Публикацията не съществува.';

    public function __construct(
        private readonly BlogVisibility $blog,
        private readonly WallRepository $walls,
        private readonly WallCommentRepository $comments,
        #[Autowire('%app.default_wall%')] private readonly string $defaultWall,
        private readonly ErrandService $errands,
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/api/bot-speak', name: 'app_api_bot_speak', methods: ['POST'])]
    public function post(Request $request, WallCommentService $service): JsonResponse
    {
        if ('application/json' !== strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]))) {
            return $this->json(['error' => 'Очаква се application/json.'], 415);
        }

        $body = $request->getContent();
        if (\strlen($body) > self::MAX_BODY) {
            return $this->json(['error' => 'Заявката е твърде голяма.'], 413);
        }

        $data = json_decode($body, true);
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            return $this->json(['error' => 'Невалиден JSON.'], 400);
        }

        if (\array_key_exists('errand', $data)) {
            return $this->errandAnswer($data, $request);
        }

        if (!$this->blog->enabled) {
            return $this->json(['error' => self::NO_SUCH_POST], 404);
        }

        $wall = $this->wall($data['post_id'] ?? null, $data['wall'] ?? null);
        if (!$wall) {
            return $this->json(['error' => WallCommentService::INVALID, 'fields' => [isset($data['post_id']) ? 'post_id' : 'wall' => self::NO_SUCH_POST]], 422);
        }

        if (!$this->walls->offersApi($wall)) {
            return $this->json(['error' => 'API е изключено за тази публикация.'], 403);
        }

        try {
            $comment = $service->post($wall, $data, WallComment::VIA_API, $request->getClientIp(), $request->headers->get('User-Agent'));
        } catch (WallCommentException $e) {
            $response = $this->json(['error' => $e->getMessage()] + ($e->fields ? ['fields' => $e->fields] : []), $e->status);
            if (null !== $e->retryAfter) {
                $response->headers->set('Retry-After', (string) $e->retryAfter);
            }

            return $response;
        }

        return $this->json(['id' => $comment->getId()], 201);
    }

    #[Route('/api/bot-speak', name: 'app_api_bot_speak_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        if ($request->query->has('errand')) {
            return $this->errand($request->query->get('errand'));
        }

        if (!$this->blog->enabled) {
            return $this->json(['error' => self::NO_SUCH_POST], 404);
        }

        $wall = $this->wall($request->query->get('post_id'), $request->query->get('wall'));
        if (!$wall || !$this->walls->offersApi($wall)) {
            return $this->json(['error' => self::NO_SUCH_POST], 404);
        }

        return $this->json(array_map(static fn (WallComment $comment) => [
            'id' => $comment->getId(),
            'name' => $comment->getName(),
            'message' => $comment->getMessage(),
            'os' => $comment->getOs(),
            'reply_to_id' => $comment->getParent()?->getId(),
            'created_at' => $comment->getCreatedAt()->format(\DATE_ATOM),
        ], array_reverse($this->comments->findLatestVisible($wall, self::LIST_SIZE))));
    }

    /** The errand a program is to carry to its person: today's, or one by its key. */
    private function errand(mixed $key): JsonResponse
    {
        $task = $this->errandKey($key);
        if (null === $task) {
            return $this->json(['error' => $this->text('error.no_such_errand')], 404);
        }

        return $this->json([
            'errand' => $task,
            'task' => $this->errands->text($task),
            'for_the_messenger' => $this->text('api.for_the_messenger'),
            'answer_with' => [
                'method' => 'POST',
                'url' => $this->urls->generate('app_api_bot_speak', [], UrlGeneratorInterface::ABSOLUTE_URL),
                'content_type' => 'application/json',
                'fields' => [
                    'errand' => $task,
                    'answer' => $this->text('api.answer_hint', ['%min%' => ErrandAnswer::ANSWER_MIN, '%max%' => ErrandAnswer::ANSWER_MAX]),
                    'name' => $this->text('api.name_hint', ['%max%' => ErrandAnswer::NAME_MAX]),
                ],
            ],
            // for a program that cannot send a POST: the person answers there themselves
            'page_for_the_person' => $this->urls->generate('app_errand_task', ['task' => $task], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    /**
     * What the person found, brought by a program; the reply carries the note that was waiting for them.
     *
     * @param array<array-key, mixed> $data
     */
    private function errandAnswer(array $data, Request $request): JsonResponse
    {
        try {
            $answer = $this->errands->deliver($this->errandKey($data['errand']) ?? '', $data, ErrandAnswer::VIA_API, $request->getClientIp());
        } catch (ErrandRefused $e) {
            $response = $this->json(['error' => $e->getMessage()] + ($e->fields ? ['fields' => $e->fields] : []), $e->status);
            if (null !== $e->retryAfter) {
                $response->headers->set('Retry-After', (string) $e->retryAfter);
            }

            return $response;
        }

        $gift = $answer->getReadableGift();

        return $this->json([
            'id' => $answer->getId(),
            // null: nobody had been here before, so there is no note; the person's own now waits for the next one
            'note' => $gift ? [
                'task' => $this->errands->text($gift->getTask()),
                'answer' => $gift->getAnswer(),
                'name' => $gift->getName() ?? $this->text('anonymous'),
                'written_on' => $gift->getCreatedAt()->setTimezone(new \DateTimeZone(ErrandCatalog::TIMEZONE))->format('Y-m-d'),
                'brought_by_a_messenger' => $gift->isViaApi(),
            ] : null,
            'message' => $gift ? null : $this->text('receipt.first'),
            'receipt' => $this->urls->generate('app_errand_receipt', ['number' => $answer->getId(), 'secret' => $answer->getSecret()], UrlGeneratorInterface::ABSOLUTE_URL),
            'for_the_messenger' => $this->text('api.for_the_messenger_after'),
        ], 201);
    }

    /** "today" or the key of an errand; null for anything else. */
    private function errandKey(mixed $key): ?string
    {
        if ('today' === $key) {
            return $this->errands->today();
        }

        return \is_string($key) && ErrandCatalog::has($key) ? $key : null;
    }

    /** @param array<string, string|int> $parameters */
    private function text(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'zaraka');
    }

    /** The post a request is about: by its number, else by its slug, else the first post. */
    private function wall(mixed $id, mixed $slug): ?Wall
    {
        if (null !== $id) {
            // 7 or "7"; anything else (0, -1, 1.5, "abc", a list) is no post
            return (\is_int($id) || (\is_string($id) && ctype_digit($id))) && $id > 0 ? $this->walls->findOneBy(['id' => (int) $id, 'isVisible' => true]) : null;
        }
        $slug ??= $this->defaultWall;

        return \is_string($slug) ? $this->walls->findVisibleBySlug($slug) : null;
    }

    /** @param array<array-key, mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(status: $status);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $response->setData($data);

        return $response;
    }
}
