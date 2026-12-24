<?php

namespace App\Entity;

use App\Repository\ConversationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * STEP 9 LESSON — one persisted chat conversation.
 *
 * Before Step 9 the whole history lived in the PHP session
 * (`chat_history`). Now the database is the memory: a Conversation owns
 * its ConversationMessage rows, and the session stores only this
 * conversation's id (a pointer). Reloading the page, restarting the
 * container, or losing the session cookie no longer decides whether
 * the history exists — "New chat" archives this conversation and
 * starts a fresh one.
 */
#[ORM\Entity(repositoryClass: ConversationRepository::class)]
#[ORM\Table(name: 'conversation')]
class Conversation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Human label for the conversation list/debug views. The chat
     * controller fills it from the first user message (truncated).
     */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $title = null;

    /**
     * Inverse side of ConversationMessage::$conversation.
     *
     * @var Collection<int, ConversationMessage>
     */
    #[ORM\OneToMany(mappedBy: 'conversation', targetEntity: ConversationMessage::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $messages;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->messages = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    public function addMessage(ConversationMessage $message): self
    {
        if (!$this->messages->contains($message)) {
            $this->messages->add($message);
            $message->setConversation($this);   // keep the owning side in sync
        }

        return $this;
    }

    public function removeMessage(ConversationMessage $message): self
    {
        if ($this->messages->removeElement($message) && $message->getConversation() === $this) {
            $message->setConversation(null);
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** Called whenever a turn is appended, so $updatedAt means "last activity". */
    public function touch(): self
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
