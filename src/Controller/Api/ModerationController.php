<?php

namespace App\Controller\Api;

use App\Certificate\CertificateStatus;
use App\Entity\Certificate;
use App\Repository\CertificateRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The two addresses through which the check of the certificates (another repository: a scheduled job
 * with a local model) reads what it has not seen yet and sends back its answers.
 *
 * The answers are advice for the administrator, shown in the admin; they never hide or show a certificate.
 * Every certificate is public from the moment it is issued and only the administrator hides one.
 *
 * The contract is shared with that repository; do not change it on one side only:
 *  - header "X-Moderation-Token" with the value of MODERATION_TOKEN (not "Authorization": on shared
 *    hosting that header does not always reach PHP); a missing or wrong token gets a bare 401;
 *  - GET  /api/moderation/pending?limit=50  →  {"items":[{"id":123,"name":"…","action":"…"}]}
 *  - POST /api/moderation/verdicts  {"verdicts":[{"id":123,"verdict":"approved","reason":""}]}  →  {"updated":1,"skipped":0}
 *
 * Requests with the right token are never rate limited; only failed attempts are counted, per IP address.
 */
#[AsController]
final class ModerationController
{
    public const TOKEN_HEADER = 'X-Moderation-Token';
    public const DEFAULT_LIMIT = 50;
    public const MAX_ITEMS = 100;
    /** Room for a hundred verdicts with the longest reasons, every Cyrillic letter sent as \uXXXX. */
    private const MAX_BODY = 262144;

    public function __construct(
        private readonly CertificateRepository $certificates,
        private readonly ClockInterface $clock,
        #[Autowire('%env(MODERATION_TOKEN)%')] private readonly string $token,
        #[Target('moderation_auth.limiter')] private readonly RateLimiterFactoryInterface $failures,
    ) {
    }

    #[Route('/api/moderation/pending', name: 'app_api_moderation_pending', methods: ['GET'])]
    public function pending(Request $request): JsonResponse
    {
        if ($refusal = $this->refuse($request)) {
            return $refusal;
        }

        $limit = $request->query->get('limit');
        $limit = \is_string($limit) && ctype_digit($limit) ? min(max(1, (int) $limit), self::MAX_ITEMS) : self::DEFAULT_LIMIT;

        return $this->json(['items' => array_map(static fn (Certificate $certificate) => [
            'id' => $certificate->getId(),
            'name' => $certificate->getName(),
            'action' => $certificate->getAction(),
        ], $this->certificates->findPending($limit))]);
    }

    #[Route('/api/moderation/verdicts', name: 'app_api_moderation_verdicts', methods: ['POST'])]
    public function verdicts(Request $request): JsonResponse
    {
        if ($refusal = $this->refuse($request)) {
            return $refusal;
        }

        $body = $request->getContent();
        if (\strlen($body) > self::MAX_BODY) {
            return $this->json(['error' => 'Заявката е твърде голяма.'], 413);
        }

        $data = json_decode($body, true);
        $verdicts = \is_array($data) ? ($data['verdicts'] ?? null) : null;
        if (!\is_array($verdicts) || !array_is_list($verdicts)) {
            return $this->json(['error' => 'Очаква се JSON с поле "verdicts".'], 400);
        }
        if (\count($verdicts) > self::MAX_ITEMS) {
            return $this->json(['error' => \sprintf('Най-много %d присъди на заявка.', self::MAX_ITEMS)], 400);
        }

        // the whole request is read first: one malformed verdict means nothing is changed
        $accepted = [];
        foreach ($verdicts as $i => $item) {
            $id = \is_array($item) ? ($item['id'] ?? null) : null;
            $verdict = \is_array($item) && \is_string($item['verdict'] ?? null) ? CertificateStatus::tryFrom($item['verdict']) : null;
            $reason = \is_array($item) ? ($item['reason'] ?? '') : null;

            if (!(\is_int($id) || (\is_string($id) && ctype_digit($id))) || $id <= 0 || \strlen((string) $id) > 9
                || !\in_array($verdict, CertificateStatus::VERDICTS, true)
                || !\is_string($reason) || !mb_check_encoding($reason, 'UTF-8')
            ) {
                return $this->json(['error' => \sprintf('Невалидна присъда на позиция %d.', $i)], 400);
            }

            $reason = mb_substr(trim($reason), 0, Certificate::REASON_MAX);
            $accepted[] = [(int) $id, $verdict, '' === $reason ? null : $reason];
        }

        $now = $this->clock->now();
        $updated = 0;
        foreach ($accepted as [$id, $verdict, $reason]) {
            // each certificate is answered once: a second answer is skipped
            $updated += (int) $this->certificates->applyVerdict($id, $verdict, $reason, $now);
        }

        return $this->json(['updated' => $updated, 'skipped' => \count($accepted) - $updated]);
    }

    /** Null when the request carries the right token. */
    private function refuse(Request $request): ?JsonResponse
    {
        $given = $request->headers->get(self::TOKEN_HEADER);
        if ('' !== $this->token && \is_string($given) && hash_equals($this->token, $given)) {
            return null;
        }

        $limit = $this->failures->create((string) $request->getClientIp())->consume();
        if ($limit->isAccepted()) {
            return new JsonResponse(null, 401);
        }

        $response = new JsonResponse(null, 429);
        $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

        return $response;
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
