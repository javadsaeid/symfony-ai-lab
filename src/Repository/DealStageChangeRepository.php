<?php

namespace App\Repository;

use App\Entity\DealStageChange;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Stage-log queries: one deal's loop, oldest first — the order the
 * stages actually happened.
 */
class DealStageChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DealStageChange::class);
    }

    /**
     * @return DealStageChange[] chronological (oldest → newest)
     */
    public function findByDeal(int $dealId): array
    {
        return $this->findBy(['deal' => $dealId], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * History for several deals at once (company page), keyed by deal id.
     *
     * @param list<int> $dealIds
     *
     * @return array<int, DealStageChange[]>
     */
    public function findByDealIds(array $dealIds): array
    {
        if ([] === $dealIds) {
            return [];
        }

        $rows = $this->createQueryBuilder('c')
            ->where('c.deal IN (:dealIds)')
            ->setParameter('dealIds', $dealIds)
            ->orderBy('c.createdAt', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();

        $byDeal = [];
        foreach ($rows as $row) {
            $byDeal[$row->getDeal()->getId()][] = $row;
        }

        return $byDeal;
    }
}
