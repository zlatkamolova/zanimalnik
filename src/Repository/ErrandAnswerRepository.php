<?php

namespace App\Repository;

use App\Entity\ErrandAnswer;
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
     * Notes that nobody has received yet and that may go to this sender: not hidden and not their own.
     * Answers to the same errand first, then the ones that have waited longest.
     *
     * @return list<int> ids
     */
    public function waitingFor(string $task, string $ipHash, int $limit): array
    {
        return array_map('intval', $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT id FROM errand_answers WHERE given_at IS NULL AND is_hidden = 0 AND ip_hash <> :sender ORDER BY (task = :task) DESC, id ASC LIMIT '.$limit,
            ['sender' => $ipHash, 'task' => $task],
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
            'UPDATE errand_answers SET given_at = :now WHERE id = :id AND given_at IS NULL AND is_hidden = 0',
            ['now' => $now->format('Y-m-d H:i:s'), 'id' => $id],
        );
    }

    /**
     * When this sender left their notes since $since, oldest first.
     *
     * @return list<\DateTimeImmutable>
     */
    public function timesBySender(string $ipHash, \DateTimeImmutable $since): array
    {
        return array_column($this->createQueryBuilder('a')
            ->select('a.createdAt')
            ->andWhere('a.ipHash = :sender')->setParameter('sender', $ipHash)
            ->andWhere('a.createdAt > :since')->setParameter('since', $since)
            ->orderBy('a.createdAt', 'ASC')
            ->getQuery()
            ->getArrayResult(), 'createdAt');
    }

    /**
     * For the admin list, newest first.
     *
     * @return list<ErrandAnswer>
     */
    public function findForAdmin(?bool $hidden, int $page, int $perPage): array
    {
        return $this->findBy(null === $hidden ? [] : ['isHidden' => $hidden], ['id' => 'DESC'], $perPage, ($page - 1) * $perPage);
    }

    public function countForAdmin(?bool $hidden): int
    {
        return $this->count(null === $hidden ? [] : ['isHidden' => $hidden]);
    }
}
