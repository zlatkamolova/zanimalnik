<?php

namespace App\Errand;

use App\Entity\ErrandAnswer;
use App\Entity\User;
use App\Entity\WallComment;
use App\Repository\ErrandAnswerRepository;
use App\Wall\WallCommentService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Заръка": the site asks a person to do one small thing in the real world and to say what they found.
 *
 * The only way an answer gets saved, for the form and for /api/bot-speak alike: validation, the ban on
 * links, the daily limit, the record, and the exchange. The exchange is the point: the answer is not
 * published; its author at once receives the note of somebody before them, and that note is never
 * given to anybody else. A new note is handed on only after the administrator has approved it.
 */
final class ErrandService
{
    /** Answers through the form from one sender in 24 hours: enough for a household or a classroom, too few to collect other people's notes. */
    public const PER_DAY = 10;

    /** The same for /api/bot-speak: an assistant brings the answers of many people from the same few addresses. */
    public const API_PER_DAY = 60;

    /** After this long the hash of the sender's address is deleted from a note (forgetOldSenders(), run on a schedule). */
    public const FORGET_SENDER = '-30 days';

    /** How many waiting notes are tried before giving up; more than one only when two people answer at the same moment. */
    private const CANDIDATES = 5;

    public function __construct(
        private readonly ErrandAnswerRepository $answers,
        private readonly WallCommentService $senders,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly ErrandNotifier $notifier,
    ) {
    }

    public function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone(ErrandCatalog::TIMEZONE));
    }

    /** Key of today's errand. */
    public function today(): string
    {
        return ErrandCatalog::forDate($this->now());
    }

    /**
     * Deletes the hash of the sender's address from the notes older than FORGET_SENDER.
     * Run by the cron job of the site (App\Command\PostDeployCommand, every 5 minutes), so it holds
     * whether or not anybody leaves a new note.
     *
     * @return int how many notes were cleaned
     */
    public function forgetOldSenders(): int
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone(date_default_timezone_get()));

        return $this->answers->forgetSenders($now->modify(self::FORGET_SENDER));
    }

    public function text(string $task): string
    {
        return $this->translator->trans(ErrandCatalog::textKey($task), [], 'zaraka');
    }

    /**
     * Takes the answer and hands its author the note that was waiting for them (ErrandAnswer::getGift()).
     *
     * @param array<array-key, mixed> $input answer and optionally name; anything else is ignored
     * @param User|null               $user  the author, when logged in: the note is kept in their profile
     *
     * @throws ErrandRefused when the answer is not saved
     */
    public function deliver(string $task, array $input, string $via, ?string $ip, ?User $user = null): ErrandAnswer
    {
        if (!ErrandCatalog::has($task)) {
            throw new ErrandRefused(422, $this->trans('error.invalid'), ['errand' => $this->trans('error.no_such_errand')]);
        }

        [$values, $errors] = $this->validate($input);
        if ($errors) {
            throw new ErrandRefused(422, $this->trans('error.invalid'), $errors);
        }

        // stored like every other time of the site, in the server's own zone
        $now = \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $ipHash = $this->senders->ipHash($ip);
        $this->checkLimit($ipHash, $via, $now);

        $answer = $this->em->wrapInTransaction(function () use ($task, $values, $via, $ipHash, $user, $now): ErrandAnswer {
            $answer = new ErrandAnswer($task, $values['answer'], $values['name'], $via, $ipHash, $now);
            $answer->setUser($user);
            foreach ($this->answers->waitingFor($task, $ipHash, $user, self::CANDIDATES) as $id) {
                if ($this->answers->claim($id, $now)) {
                    $answer->setGift($this->answers->find($id));
                    break;
                }
            }
            $this->em->persist($answer);
            $this->em->flush();

            return $answer;
        });

        // one e-mail when the list for approval stops being empty, not one for every note
        if (1 === $this->answers->count(['isApproved' => false, 'isHidden' => false])) {
            $this->notifier->waitsForApproval($answer);
        }

        return $answer;
    }

    /**
     * @param array<array-key, mixed> $input
     *
     * @return array{array{answer: string, name: ?string}, array<string, string>} [clean values, text per wrong field]
     */
    private function validate(array $input): array
    {
        $errors = [];

        $answer = $input['answer'] ?? null;
        if (!\is_string($answer) || '' === ($answer = trim(str_replace(["\r\n", "\r"], "\n", $answer)))) {
            $errors['answer'] = $this->trans('error.required');
            $answer = '';
        } elseif (!mb_check_encoding($answer, 'UTF-8') || preg_match('/[\x00-\x09\x0B-\x1F\x7F]/', $answer)) {
            $errors['answer'] = $this->trans('error.characters');
        } elseif (mb_strlen($answer) < ErrandAnswer::ANSWER_MIN || mb_strlen($answer) > ErrandAnswer::ANSWER_MAX) {
            $errors['answer'] = $this->trans('error.answer_length', ['%min%' => ErrandAnswer::ANSWER_MIN, '%max%' => ErrandAnswer::ANSWER_MAX]);
        } elseif (preg_match(WallCommentService::LINK, $answer)) {
            $errors['answer'] = $this->trans('error.links');
        }

        $name = $input['name'] ?? null;
        if (null !== $name && !\is_string($name)) {
            $errors['name'] = $this->trans('error.characters');
            $name = null;
        } elseif (null !== $name && '' === ($name = trim($name))) {
            $name = null;
        } elseif (null !== $name) {
            if (!mb_check_encoding($name, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $name)) {
                $errors['name'] = $this->trans('error.characters');
            } elseif (mb_strlen($name) > ErrandAnswer::NAME_MAX) {
                $errors['name'] = $this->trans('error.name_length', ['%max%' => ErrandAnswer::NAME_MAX]);
            } elseif (preg_match(WallCommentService::LINK, $name)) {
                $errors['name'] = $this->trans('error.links');
            } elseif (WallComment::isReservedName($name)) {
                // a note signed "Занималник" would look like the site's own
                $errors['name'] = $this->trans('error.reserved');
            }
        }

        return [['answer' => $answer, 'name' => $name], $errors];
    }

    private function checkLimit(string $ipHash, string $via, \DateTimeImmutable $now): void
    {
        $limit = ErrandAnswer::VIA_API === $via ? self::API_PER_DAY : self::PER_DAY;
        $mine = $this->answers->timesBySender($ipHash, $via, $now->modify('-1 day'));
        if (\count($mine) >= $limit) {
            // the answer that has to leave the window before the next one is accepted
            $blocking = $mine[\count($mine) - $limit];

            throw new ErrandRefused(429, $this->trans('error.too_many'), [], max(1, $blocking->modify('+1 day')->getTimestamp() - $now->getTimestamp() + 1));
        }
    }

    /** @param array<string, string|int> $parameters */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'zaraka');
    }
}
