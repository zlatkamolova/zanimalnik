<?php

namespace App\Controller\Api;

use App\Entity\Wall;
use App\Entity\WallComment;
use App\Repository\WallCommentRepository;
use App\Repository\WallRepository;
use App\Wall\WallCommentException;
use App\Wall\WallCommentService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * JSON API of the blog's public comments. No session, no cookies, no CORS headers.
 * One address for every post: "post_id" (the number of the post) in the JSON of a POST or in the
 * query of a GET says which one; "wall" with the slug of the post does the same. Without either
 * the comment goes to the first post (app.default_wall), as it always has.
 * Comments are saved by WallCommentService, the same one the form uses.
 */
#[AsController]
final class BotSpeakController
{
    /** Room for the longest comment even when every Cyrillic letter is sent as \uXXXX (6 bytes each), as many JSON libraries do. */
    public const MAX_BODY = 16384;
    private const LIST_SIZE = 100;
    private const NO_SUCH_POST = 'Публикацията не съществува.';

    public function __construct(
        private readonly WallRepository $walls,
        private readonly WallCommentRepository $comments,
        #[Autowire('%app.default_wall%')] private readonly string $defaultWall,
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

        $wall = $this->wall($data['post_id'] ?? null, $data['wall'] ?? null);
        if (!$wall) {
            return $this->json(['error' => WallCommentService::INVALID, 'fields' => [isset($data['post_id']) ? 'post_id' : 'wall' => self::NO_SUCH_POST]], 422);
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
        $wall = $this->wall($request->query->get('post_id'), $request->query->get('wall'));
        if (!$wall) {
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

    /** The post a request is about: by its number, else by its slug, else the first post. */
    private function wall(mixed $id, mixed $slug): ?Wall
    {
        if (null !== $id) {
            // 7 or "7"; anything else (0, -1, 1.5, "abc", a list) is no post
            return (\is_int($id) || (\is_string($id) && ctype_digit($id))) && $id > 0 ? $this->walls->find((int) $id) : null;
        }
        $slug ??= $this->defaultWall;

        return \is_string($slug) ? $this->walls->findOneBySlug($slug) : null;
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
