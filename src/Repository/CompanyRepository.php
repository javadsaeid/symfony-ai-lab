<?php

namespace App\Repository;

use App\Entity\Company;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * STEP 5 LESSON — What is a repository?
 *
 * The repository is your "file cabinet" for one entity: every query that
 * fetches Companies goes through here. Controllers never write SQL/DQL —
 * they call $this->companyRepository->findAll() etc.
 *
 * Two ways to query:
 *   1. Repository methods (findAll, find, ...) — for simple cases  ← used here
 *   2. DQL / QueryBuilder — Doctrine's SQL-like language, e.g.
 *          $qb->select('c')->from(Company::class, 'c')
 *             ->where('c.name LIKE :q')->setParameter('q', '%Acme%');
 *      Doctrine translates DQL to real PostgreSQL SQL for you.
 *
 * In this project the repositories that matter for AI are the ones that
 * turn CRM data into compact strings the model can read (see
 * CompanyRepository::searchForAi()).
 */
class CompanyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Company::class);
    }

    /**
     * Search companies by (partial) name — powers the UI search box
     * and, later, the AI tool "find_companies".
     *
     * LESSON: DQL is NOT SQL. PostgreSQL's ILIKE is unknown to Doctrine's
     * parser ("Expected =, <, <= ... got 'ILIKE'"), so we emulate
     * case-insensitivity portably: LOWER(column) LIKE lowercased pattern.
     *
     * @return Company[]
     */
    public function search(string $query): array
    {
        return $this->createQueryBuilder('c')
            ->where('LOWER(c.name) LIKE :q')       # portable, works on any DB
            ->orWhere('LOWER(c.industry) LIKE :q') # NULL industry → NULL → no match (fine)
            ->setParameter('q', '%'.mb_strtolower($query).'%')  # bind lowercase too
            ->orderBy('c.name')
            ->getQuery()
            ->getResult();                  # DQL → SQL executed → array of Company objects
    }

    /**
     * Exact company lookup, case-insensitive — used by AI deal intake so
     * "acme manufacturing" reuses the existing Acme Manufacturing row
     * instead of creating a duplicate. Returns null when unknown.
     */
    public function findOneByName(string $name): ?Company
    {
        return $this->createQueryBuilder('c')
            ->where('LOWER(c.name) = :name')
            ->setParameter('name', mb_strtolower(trim($name)))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Compact text representation for the AI: instead of dumping raw rows,
     * we give the model exactly what it needs to answer questions.
     *
     * @return list<string> e.g. ["Acme Corp (Manufacturing, 3 contacts, 2 deals, €45000 open)"]
     */
    public function summarizeForAi(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('c.name, c.industry, COUNT(DISTINCT ct.id) AS contacts, COUNT(DISTINCT d.id) AS deals')
            ->leftJoin('c.contacts', 'ct')
            ->leftJoin('c.deals', 'd')
            ->groupBy('c.id')               # aggregate query: GROUP BY company
            ->orderBy('c.name')
            ->getQuery()
            ->getArrayResult();              # returns arrays, not objects

        return array_map(
            static fn (array $row): string => \sprintf(
                '%s (%s — %d contacts, %d deals)',
                $row['name'],
                $row['industry'] ?? 'unknown industry',
                (int) $row['contacts'],
                (int) $row['deals'],
            ),
            $rows,
        );
    }
}
