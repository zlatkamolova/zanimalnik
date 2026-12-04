<?php

namespace App\Errand;

use App\Entity\ErrandAnswer;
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
 * given to anybody else.
 */
final class ErrandService
{
    /** Answers from one sender in 24 hours: enough for a household, too few to collect other people's notes. */
    public const PER_DAY = 5;

    /** How many waiting notes are tried before giving up; more than one only when two people answer at the same moment. */
    private const CANDIDATES = 5;

    public function __construct(
        private readonly ErrandAnswerRepository $answers,
        private readonly WallCommentService $senders,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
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

    public function text(string $task): string
    {
        return $this->translator->trans(ErrandCatalog::textKey($task), [], 'zaraka');
    }

    /**
     * Takes the answer and hands its author the note that was waiting for them (ErrandAnswer::getGift()).
     *
     * @param array<array-key, mixed> $input answer and optionally name; anything else is ignored
     *
     * @throws ErrandRefused when the answer is not saved
     */
    public function deliver(string $task, array $input, string $via, ?string $ip): ErrandAnswer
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
        $this->checkLimit($ipHash, $now);

        return $this->em->wrapInTransaction(function () use ($task, $values, $via, $ipHash, $now): ErrandAnswer {
            $answer = new ErrandAnswer($task, $values['answer'], $values['name'], $via, $ipHash, $now);
            foreach ($this->answers->waitingFor($task, $ipHash, self::CANDIDATES) as $id) {
                if ($this->answers->claim($id, $now)) {
                    $answer->setGift($this->answers->find($id));
                    break;
                }
            }
            $this->em->persist($answer);
            $this->em->flush();

            return $answer;
        });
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

    private function checkLimit(string $ipHash, \DateTimeImmutable $now): void
    {
        $mine = $this->answers->timesBySender($ipHash, $now->modify('-1 day'));
        if (\count($mine) >= self::PER_DAY) {
            // the answer that has to leave the window before the next one is accepted
            $blocking = $mine[\count($mine) - self::PER_DAY];

            throw new ErrandRefused(429, $this->trans('error.too_many'), [], max(1, $blocking->modify('+1 day')->getTimestamp() - $now->getTimestamp() + 1));
        }
    }

    /** @param array<string, string|int> $parameters */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'zaraka');
    }
}
