<?php

namespace App\Repository;

use App\Ai\VectorLiteral;
use App\Entity\Activity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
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

    // ------------------------------------------------------------------
    // STEP 10 LESSON — the embedding column IS mapped on the entity
    // (via the custom `vector` DBAL type, App\Doctrine\Type\VectorType),
    // so storing/reading single values could go through ORM. The
    // methods below still use SQL for the part DQL cannot express:
    // the `<=>` cosine-distance operator and the `::vector` cast in
    // nearest-neighbour search.
    // ------------------------------------------------------------------

    public function hasEmbeddings(): bool
    {
        $count = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM activity WHERE embedding IS NOT NULL',
        );

        return (int) $count > 0;
    }

    /**
     * @return list<int> ids of activities that already have an embedding
     */
    public function embeddedIds(): array
    {
        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT id FROM activity WHERE embedding IS NOT NULL ORDER BY id ASC',
        );

        return array_map('intval', $ids);
    }

    /**
     * @param list<float> $vector
     */
    public function storeEmbedding(int $activityId, array $vector): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE activity SET embedding = :vector::vector WHERE id = :id',
            ['vector' => VectorLiteral::format($vector), 'id' => $activityId],
        );
    }

    /**
     * Nearest activities by cosine distance (`<=>`: smaller = closer).
     *
     * @param list<float> $vector
     *
     * @return list<array<string, mixed>> rows with distance, best first
     */
    public function findSimilarByEmbedding(array $vector, int $limit = 3): array
    {
        $literal = VectorLiteral::format($vector);

        return $this->getEntityManager()->getConnection()->fetchAllAssociative(
            <<<'SQL'
                SELECT a.type, a.subject, a.body, a.happened_at,
                       ct.first_name, ct.last_name, c.name AS company_name,
                       (a.embedding <=> :vector::vector) AS distance
                FROM activity a
                JOIN contact ct ON ct.id = a.contact_id
                JOIN company c ON c.id = ct.company_id
                WHERE a.embedding IS NOT NULL
                ORDER BY a.embedding <=> :vector::vector ASC
                LIMIT :limit
                SQL,
            ['vector' => $literal, 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );
    }
}
