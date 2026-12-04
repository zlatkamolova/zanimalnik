<?php

namespace App\Repository;

use App\Entity\ErrandAnswer;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ErrandAnswer> */
class ErrandAnswerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ErrandAnswer::class);
    }

    /** By the number in an address; anything that cannot be a number of ours is simply not found. */
    public function findByNumber(string $number): ?ErrandAnswer
    {
        return ctype_digit($number) && \strlen($number) <= 9 ? $this->find((int) $number) : null;
    }

    /**
     * Notes that nobody has received yet and that may go to this sender: approved, not hidden and not their own.
     * Answers to the same errand first, then the ones that have waited longest.
     *
     * @return list<int> ids
     */
    public function waitingFor(string $task, string $ipHash, ?User $user, int $limit): array
    {
        return array_map('intval', $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT id FROM errand_answers WHERE given_at IS NULL AND is_approved = 1 AND is_hidden = 0'
            .' AND (ip_hash IS NULL OR ip_hash <> :sender) AND (user_id IS NULL OR user_id <> :user)'
            .' ORDER BY (task = :task) DESC, id ASC LIMIT '.$limit,
            ['sender' => $ipHash, 'user' => $user?->getId() ?? 0, 'task' => $task],
        ));
    }

    /**
     * Takes a waiting note for one receiver. Two people answering at the same moment can never take the same one.
     *
     * @return bool whether the note was still waiting and is now taken
     */
    public function claim(int $id, \DateTimeImmutable $now): bool
    {
        return 1 === $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE errand_answers SET given_at = :now WHERE id = :id AND given_at IS NULL AND is_approved = 1 AND is_hidden = 0',
            ['now' => $now->format('Y-m-d H:i:s'), 'id' => $id],
        );
    }

    /**
     * When this sender left their notes in this way (form or API) since $since, oldest first.
     *
     * @return list<\DateTimeImmutable>
     */
    public function timesBySender(string $ipHash, string $via, \DateTimeImmutable $since): array
    {
        return array_column($this->createQueryBuilder('a')
            ->select('a.createdAt')
            ->andWhere('a.ipHash = :sender')->setParameter('sender', $ipHash)
            ->andWhere('a.via = :via')->setParameter('via', $via)
            ->andWhere('a.createdAt > :since')->setParameter('since', $since)
            ->orderBy('a.createdAt', 'ASC')
            ->getQuery()
            ->getArrayResult(), 'createdAt');
    }

    /** Forgets who sent the notes left before $before: the hash is only needed for the daily limit and the exchange. */
    public function forgetSenders(\DateTimeImmutable $before): int
    {
        return (int) $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE errand_answers SET ip_hash = NULL WHERE ip_hash IS NOT NULL AND created_at < :before',
            ['before' => $before->format('Y-m-d H:i:s')],
        );
    }

    /**
     * The notes of a logged-in author, newest first.
     *
     * @return list<ErrandAnswer>
     */
    public function findByAuthor(User $user, int $limit, int $offset = 0): array
    {
        return $this->findBy(['user' => $user], ['id' => 'DESC'], $limit, $offset);
    }

    /**
     * For the admin list, newest first; the ones waiting for approval oldest first, in the order they are handed on.
     *
     * @param array<string, bool> $criteria
     *
     * @return list<ErrandAnswer>
     */
    public function findForAdmin(array $criteria, bool $oldestFirst, int $page, int $perPage): array
    {
        return $this->findBy($criteria, ['id' => $oldestFirst ? 'ASC' : 'DESC'], $perPage, ($page - 1) * $perPage);
    }
}
