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
        return $wall->isVisible() && $this->blogApiEnabled && $wall->isApiEnabled();
    }

    public function findVisibleBySlug(string $slug): ?Wall
    {
        return $this->findOneBy(['slug' => $slug, 'isVisible' => true]);
    }

    /** @return list<Wall> */
    public function findVisibleNewestFirst(?int $limit = null): array
    {
        return $this->findBy(['isVisible' => true], ['publishedAt' => 'DESC', 'id' => 'DESC'], $limit);
    }
}
