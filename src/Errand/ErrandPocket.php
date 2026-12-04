<?php

namespace App\Errand;

use App\Entity\ErrandAnswer;
use App\Entity\User;
use App\Repository\ErrandAnswerRepository;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a visitor's own notes are found again, so that the secret address does not have to be written down:
 * in the profile for a logged-in author (ErrandAnswer::$user), otherwise in a cookie of this browser that holds
 * the numbers and keys of the last few notes. The cookie is never set for somebody who has left no note.
 */
final class ErrandPocket
{
    public const COOKIE = 'zaraki';
    /** How many notes are remembered and listed. */
    public const SIZE = 10;
    private const LIFETIME = '+1 year';

    public function __construct(private readonly ErrandAnswerRepository $answers)
    {
    }

    /**
     * The visitor's own notes, newest first.
     *
     * @return list<ErrandAnswer>
     */
    public function notes(Request $request, ?User $user): array
    {
        if ($user) {
            return $this->answers->findByAuthor($user, self::SIZE);
        }

        $notes = [];
        foreach ($this->read($request) as $number => $secret) {
            $answer = $this->answers->findByNumber((string) $number);
            if ($answer && hash_equals($answer->getSecret(), $secret)) {
                $notes[] = $answer;
            }
        }

        return $notes;
    }

    /**
     * Remembers a note for the visitor who has just shown its key: in the profile when logged in and the note
     * is nobody's yet, otherwise in the cookie.
     *
     * @return bool whether the profile was changed and has to be saved
     */
    public function keep(ErrandAnswer $answer, Request $request, Response $response, ?User $user): bool
    {
        if ($user) {
            if (null === $answer->getUser()) {
                $answer->setUser($user);

                return true;
            }

            return false;
        }

        $kept = $this->read($request);
        if (($kept[$answer->getId()] ?? null) !== $answer->getSecret()) {
            $kept = \array_slice([$answer->getId() => $answer->getSecret()] + $kept, 0, self::SIZE, true);
            $value = implode('-', array_map(static fn (int $number, string $secret) => $number.'.'.$secret, array_keys($kept), $kept));
            $response->headers->setCookie(Cookie::create(self::COOKIE, $value, new \DateTimeImmutable(self::LIFETIME), '/zaraka', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));
        }

        return false;
    }

    /** @return array<int, string> number => key, newest first; whatever is not in our format is dropped */
    private function read(Request $request): array
    {
        $kept = [];
        foreach (explode('-', $request->cookies->getString(self::COOKIE)) as $pair) {
            if (preg_match('/^([1-9]\d{0,8})\.([0-9a-f]{40})$/', $pair, $m) && \count($kept) < self::SIZE) {
                $kept[(int) $m[1]] = $m[2];
            }
        }

        return $kept;
    }
}
