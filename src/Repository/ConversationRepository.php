<?php

namespace App\Repository;

use App\Entity\Conversation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * STEP 9 LESSON — conversations themselves need no custom queries yet:
 * the chat controller looks one up by the id stored in the session
 * (inherited find()). Message queries live in
 * ConversationMessageRepository.
 */
class ConversationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Conversation::class);
    }
}
