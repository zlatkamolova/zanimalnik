<?php

namespace App\Repository;

use App\Entity\Wall;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** @extends ServiceEntityRepository<Wall> */
class WallRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        #[Autowire('%env(bool:BLOG_API_ENABLED)%')] private readonly bool $blogApiEnabled,
    ) {
        parent::__construct($registry, Wall::class);
    }

    public function offersApi(Wall $wall): bool
    {
        return $this->blogApiEnabled && $wall->isApiEnabled();
    }

    public function findOneBySlug(string $slug): ?Wall
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /** @return list<Wall> */
    public function findNewestFirst(?int $limit = null): array
    {
        return $this->findBy([], ['publishedAt' => 'DESC', 'id' => 'DESC'], $limit);
    }
}
