<?php

namespace App\Repository;

use App\Entity\Contact;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Contact queries. See CompanyRepository for the lesson on repositories.
 */
class ContactRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Contact::class);
    }

    /**
     * Find contacts whose name/email matches the query, loading their
     * Company in the SAME query (JOIN) to avoid N+1 queries.
     *
     * Same DQL lesson as CompanyRepository: no ILIKE — use LOWER() LIKE.
     *
     * @return Contact[]
     */
    public function search(string $query): array
    {
        $q = '%'.mb_strtolower($query).'%';

        return $this->createQueryBuilder('ct')
            ->join('ct.company', 'c')       # JOIN company — one SQL query, not two
            ->where('LOWER(ct.firstName) LIKE :q')
            ->orWhere('LOWER(ct.lastName) LIKE :q')
            ->orWhere('LOWER(ct.email) LIKE :q')
            ->orWhere('LOWER(c.name) LIKE :q')    # also match the company name
            ->setParameter('q', $q)
            ->orderBy('ct.lastName')
            ->getQuery()
            ->getResult();
    }

    /**
     * Contacts of one company, used by the company detail page and the
     * AI tool "get_company_profile".
     *
     * @return Contact[]
     */
    public function findByCompany(int $companyId): array
    {
        return $this->createQueryBuilder('ct')
            ->where('ct.company = :companyId')
            ->setParameter('companyId', $companyId)
            ->orderBy('ct.lastName')
            ->getQuery()
            ->getResult();
    }

    /**
     * Plain-text directory for the AI ("who is our contact at Acme?").
     *
     * @return list<string>
     */
    public function directoryForAi(): array
    {
        $rows = $this->createQueryBuilder('ct')
            ->select('ct.firstName, ct.lastName, ct.email, c.name AS company')
            ->join('ct.company', 'c')
            ->orderBy('c.name')
            ->addOrderBy('ct.lastName')
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn (array $row): string => \sprintf(
                '%s %s <%s> — %s',
                $row['firstName'],
                $row['lastName'],
                $row['email'],
                $row['company'],
            ),
            $rows,
        );
    }
}
