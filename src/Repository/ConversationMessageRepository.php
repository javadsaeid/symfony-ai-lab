<?php

namespace App\Repository;

use App\Entity\ConversationMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * STEP 9 LESSON — loading history for the prompt.
 *
 * The agent is stateless (Step 3): every request re-sends the history.
 * Sending *all* of it forever would grow cost/context without bound,
 * so we load only the most recent N turns, then reverse them back
 * into chronological order for display and for the MessageBag.
 */
class ConversationMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ConversationMessage::class);
    }

    /**
     * @return ConversationMessage[] oldest → newest, at most $limit rows
     */
    public function findRecentByConversation(int $conversationId, int $limit = 20): array
    {
        $rows = $this->createQueryBuilder('m')
            ->where('m.conversation = :conversationId')
            ->setParameter('conversationId', $conversationId)
            ->orderBy('m.createdAt', 'DESC')   # newest first…
            ->addOrderBy('m.id', 'DESC')       # …id breaks same-second ties
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_reverse($rows);           # …then flip to chronological
    }
}
