<?php

namespace App\Repository;

use App\Certificate\CertificateStatus;
use App\Entity\Certificate;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Certificate> */
class CertificateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Certificate::class);
    }

    /** By the number in an address; anything that cannot be a number of ours is simply not found. */
    public function findByNumber(string $number): ?Certificate
    {
        if (!ctype_digit($number) || \strlen($number) > 9) {
            return null;
        }

        return $this->find((int) $number);
    }

    public function findPublicByNumber(string $number): ?Certificate
    {
        $certificate = $this->findByNumber($number);

        return $certificate?->isPublic() ? $certificate : null;
    }

    /**
     * The certificates of a logged-in owner, newest first; the hidden ones too, they are still theirs.
     *
     * @return list<Certificate>
     */
    public function findByOwner(User $user, int $page, int $perPage): array
    {
        return $this->findBy(['user' => $user], ['id' => 'DESC'], $perPage, ($page - 1) * $perPage);
    }

    /**
     * The public register: everything that is not hidden, newest first.
     *
     * @return list<Certificate>
     */
    public function findPublicPage(int $page, int $perPage): array
    {
        return $this->findBy(['isHidden' => false], ['id' => 'DESC'], $perPage, ($page - 1) * $perPage);
    }

    public function countPublic(): int
    {
        return $this->count(['isHidden' => false]);
    }

    /**
     * For the sitemap.
     *
     * @return list<array{id: int, createdAt: \DateTimeImmutable}>
     */
    public function publicForSitemap(int $limit): array
    {
        return $this->createQueryBuilder('c')
            ->select('c.id', 'c.createdAt')
            ->andWhere('c.isHidden = false')
            ->orderBy('c.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * What the check has not seen yet, oldest first.
     *
     * @return list<Certificate>
     */
    public function findPending(int $limit): array
    {
        return $this->findBy(['status' => CertificateStatus::Pending], ['id' => 'ASC'], $limit);
    }

    /**
     * Records the advice of the check, once: a certificate that already has an answer is left as it is.
     * Whether the certificate is hidden is never touched here.
     *
     * @return bool whether the certificate was updated
     */
    public function applyVerdict(int $id, CertificateStatus $verdict, ?string $reason, \DateTimeImmutable $now): bool
    {
        return 1 === $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE certificates SET status = :verdict, verdict_reason = :reason, checked_at = :now WHERE id = :id AND status = :pending',
            [
                'verdict' => $verdict->value,
                'reason' => $reason,
                'now' => $now->format('Y-m-d H:i:s'),
                'id' => $id,
                'pending' => CertificateStatus::Pending->value,
            ],
        );
    }

    /**
     * For the admin list, newest first.
     *
     * @param list<CertificateStatus> $statuses
     * @param ?bool                   $hidden   null = both the shown and the hidden ones
     *
     * @return list<Certificate>
     */
    public function findForAdmin(array $statuses, ?bool $hidden, int $page, int $perPage): array
    {
        return $this->findBy(['status' => $statuses] + (null === $hidden ? [] : ['isHidden' => $hidden]), ['id' => 'DESC'], $perPage, ($page - 1) * $perPage);
    }

    /** @param list<CertificateStatus> $statuses */
    public function countForAdmin(array $statuses, ?bool $hidden): int
    {
        return $this->count(['status' => $statuses] + (null === $hidden ? [] : ['isHidden' => $hidden]));
    }

    /** @return array<string, int> how many shown (not hidden) certificates there are per advice of the check, plus "hidden" */
    public function countsForAdmin(): array
    {
        $counts = array_fill_keys(array_map(static fn (CertificateStatus $status) => $status->value, CertificateStatus::cases()), 0) + ['hidden' => 0];
        foreach ($this->getEntityManager()->getConnection()->fetchAllAssociative('SELECT status, is_hidden, COUNT(*) AS n FROM certificates GROUP BY status, is_hidden') as $row) {
            $counts[$row['is_hidden'] ? 'hidden' : $row['status']] += (int) $row['n'];
        }

        return $counts;
    }
}
