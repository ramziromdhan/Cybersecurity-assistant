<?php

namespace App\Repository;

use App\Entity\ScanResult;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ScanResult>
 */
class ScanResultRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ScanResult::class);
    }

    /**
     * Find recent scans for a user
     *
     * @param User $user
     * @param int $limit
     * @return ScanResult[]
     */
    public function findRecentByUser(User $user, int $limit = 10): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.user = :user')
            ->setParameter('user', $user)
            ->orderBy('s.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Count scans by user
     */
    public function countByUser(User $user): int
    {
        return $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->where('s.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Get average score for a user
     */
    public function getAverageScoreByUser(User $user): ?float
    {
        $result = $this->createQueryBuilder('s')
            ->select('AVG(s.score)')
            ->where('s.user = :user')
            ->andWhere('s.success = true')
            ->andWhere('s.score IS NOT NULL')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();

        return $result ? (float) $result : null;
    }
}