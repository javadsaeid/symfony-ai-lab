<?php

namespace App\Tests\Entity;

use App\Entity\Conversation;
use App\Entity\ConversationMessage;
use PHPUnit\Framework\TestCase;

final class ConversationTest extends TestCase
{
    public function testAddMessageSyncsBothSides(): void
    {
        $conversation = new Conversation();
        $message = (new ConversationMessage())->setRole('user')->setContent('hi');

        $conversation->addMessage($message);

        self::assertTrue($conversation->getMessages()->contains($message));
        self::assertSame($conversation, $message->getConversation());
        $view = $message->toArray();
        self::assertSame('user', $view['role']);
        self::assertSame('hi', $view['content']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $view['createdAt']);

        $conversation->addMessage($message); // idempotent
        self::assertCount(1, $conversation->getMessages());
    }

    public function testRemoveMessageDetachesOwningSide(): void
    {
        $conversation = new Conversation();
        $message = (new ConversationMessage())->setRole('assistant')->setContent('yo');
        $conversation->addMessage($message);

        $conversation->removeMessage($message);

        self::assertFalse($conversation->getMessages()->contains($message));
        self::assertNull($message->getConversation());
    }

    public function testInvalidRoleIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new ConversationMessage())->setRole('tool');
    }

    public function testTouchOnlyMovesUpdatedAtForward(): void
    {
        $conversation = new Conversation();
        $before = $conversation->getUpdatedAt();

        $conversation->touch();

        self::assertGreaterThanOrEqual($before, $conversation->getUpdatedAt());
        self::assertSame($conversation->getCreatedAt(), $before);
    }
}
