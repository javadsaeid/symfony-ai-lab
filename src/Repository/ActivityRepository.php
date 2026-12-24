<?php

namespace App\Repository;

use App\Entity\Activity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Activity queries — activities are the "conversation history" of a CRM
 * contact, and the most natural input for AI summaries (Step 7+).
 */
class ActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Activity::class);
    }

    /**
     * Latest activities of one contact (detail page timeline).
     *
     * @return Activity[]
     */
    public function findRecentByContact(int $contactId, int $limit = 20): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.contact = :contactId')
            ->setParameter('contactId', $contactId)
            ->orderBy('a.happenedAt', 'DESC')   # newest first
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * All activities of one company (all its contacts), newest first —
     * fed to the AI for "summarize what happened at Acme lately".
     *
     * @return list<string> e.g. ["[call] Pricing discussion — Called Maria ..."]
     */
    public function timelineForAi(int $companyId, int $limit = 30): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('a.type, a.subject, a.body, a.happenedAt, ct.firstName, ct.lastName')
            ->join('a.contact', 'ct')
            ->where('ct.company = :companyId')
            ->setParameter('companyId', $companyId)
            ->orderBy('a.happenedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn (array $row): string => \sprintf(
                "[%s] %s (%s %s, %s)\n%s",
                $row['type'],
                $row['subject'],
                $row['firstName'],
                $row['lastName'],
                $row['happenedAt']->format('Y-m-d'),
                $row['body'],
            ),
            $rows,
        );
    }
}
