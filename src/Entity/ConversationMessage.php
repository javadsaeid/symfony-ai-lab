<?php

namespace App\Entity;

use App\Repository\ConversationMessageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * STEP 9 LESSON — one stored chat turn.
 *
 * The row shape mirrors the session array from Step 3
 * (['role' => ..., 'content' => ...]) so the controller's mapping to
 * Symfony AI messages barely changes: storage moved, logic didn't.
 * Only user/assistant turns are persisted — the system prompt lives in
 * ai.yaml, and tool calls are an internal agent-loop detail (Step 7).
 */
#[ORM\Entity(repositoryClass: ConversationMessageRepository::class)]
#[ORM\Table(name: 'conversation_message')]
class ConversationMessage
{
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';
    public const ROLES = [self::ROLE_USER, self::ROLE_ASSISTANT];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Owning side: conversation_message.conversation_id FK.
     * Deleting a conversation deletes its messages in SQL (CASCADE).
     */
    #[ORM\ManyToOne(targetEntity: Conversation::class, inversedBy: 'messages')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Conversation $conversation = null;

    #[ORM\Column(length: 20)]
    private string $role = self::ROLE_USER;

    #[ORM\Column(type: 'text')]
    private string $content = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConversation(): ?Conversation
    {
        return $this->conversation;
    }

    public function setConversation(?Conversation $conversation): self
    {
        $this->conversation = $conversation;

        return $this;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): self
    {
        if (!\in_array($role, self::ROLES, true)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown role "%s". Allowed: %s', $role, implode(', ', self::ROLES)
            ));
        }
        $this->role = $role;

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): self
    {
        $this->content = $content;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return array{role: string, content: string, createdAt: string} the chat view shape (Step 3 array + timestamp) */
    public function toArray(): array
    {
        return [
            'role' => $this->role,
            'content' => $this->content,
            'createdAt' => $this->createdAt->format('Y-m-d H:i'),
        ];
    }
}
