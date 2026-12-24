<?php

namespace App\Repository;

use App\Entity\Deal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Deal queries — this repository powers the sales-pipeline dashboard
 * and the AI answers about revenue ("how much is open?").
 */
class DealRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Deal::class);
    }

    /**
     * Pipeline overview: for every stage → count of deals + total value.
     * One aggregate SQL query:
     *   SELECT stage, COUNT(*) AS cnt, SUM(value) AS total
     *   FROM deal GROUP BY stage
     *
     * @return list<array{stage: string, cnt: int, total: float}>
     */
    public function pipelineByStage(): array
    {
        $rows = $this->createQueryBuilder('d')
            ->select('d.stage AS stage, COUNT(d.id) AS cnt, COALESCE(SUM(d.value), 0) AS total')
            ->groupBy('d.stage')
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn (array $row): array => [
                'stage' => $row['stage'],
                'cnt' => (int) $row['cnt'],
                'total' => (float) $row['total'],
            ],
            $rows,
        );
    }

    /**
     * Money not yet won or lost = the "open pipeline".
     * The AI uses this to answer "what's stuck in my pipeline?"
     *
     * @return list<string>
     */
    public function openPipelineForAi(): array
    {
        $rows = $this->createQueryBuilder('d')
            ->select('d.title, d.stage, d.value, c.name AS company, d.expectedCloseDate')
            ->join('d.company', 'c')
            ->where('d.stage NOT IN (:closed)')   # parameter binding — never interpolate!
            ->setParameter('closed', ['won', 'lost'])
            ->orderBy('d.value', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn (array $row): string => \sprintf(
                '"%s" — %s — €%s — %s%s',
                $row['title'],
                $row['stage'],
                $row['value'],
                $row['company'],
                $row['expectedCloseDate'] ? ' (close '.$row['expectedCloseDate']->format('Y-m-d').')' : '',
            ),
            $rows,
        );
    }

    /** All deals, newest first — used by the pipeline page. @return Deal[] */
    public function findLatest(int $limit = 50): array
    {
        return $this->createQueryBuilder('d')
            ->join('d.company', 'c')        # eager-load company → no lazy-load on the page
            ->addSelect('c')
            ->orderBy('d.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
