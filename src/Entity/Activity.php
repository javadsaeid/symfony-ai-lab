<?php

namespace App\Entity;

use App\Repository\ActivityRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * An interaction logged against a contact: call, email, meeting, note.
 *
 * The `body` column is free text — this is exactly the kind of data an AI
 * shines on (Step 7/10: "summarize my last 10 activities with Acme",
 * "draft a follow-up email from these notes").
 */
#[ORM\Entity(repositoryClass: ActivityRepository::class)]
#[ORM\Table(name: 'activity')]
class Activity
{
    /** Activity types (kept as constants for simplicity). */
    public const TYPES = ['call', 'email', 'meeting', 'note'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 10)]             # call | email | meeting | note
    private string $type = 'note';

    #[ORM\Column(length: 140)]
    private string $subject = '';

    /**
     * TEXT column — no length limit, holds paragraphs of notes.
     */
    #[ORM\Column(type: 'text')]
    private string $body = '';

    #[ORM\Column]                         # when the interaction happened
    private \DateTimeImmutable $happenedAt;

    /**
     * Step 10: embedding of (subject + contact/company + body), or
     * null until `crm:embed-activities` has run. Mapped via the
     * custom `vector` DBAL type (App\Doctrine\Type\VectorType);
     * nearest-neighbour SQL still lives in ActivityRepository.
     *
     * @var list<float>|null
     */
    #[ORM\Column(type: 'vector', nullable: true)]
    private ?array $embedding = null;

    /**
     * Owning side: activity.contact_id foreign key.
     * The activity belongs to ONE contact.
     */
    #[ORM\ManyToOne(targetEntity: Contact::class, inversedBy: 'activities')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Contact $contact = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->happenedAt = new \DateTimeImmutable();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): self
    {
        if (!\in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown type "%s". Allowed: %s', $type, implode(', ', self::TYPES)
            ));
        }
        $this->type = $type;

        return $this;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function setSubject(string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function setBody(string $body): self
    {
        $this->body = $body;

        return $this;
    }

    public function getHappenedAt(): \DateTimeImmutable
    {
        return $this->happenedAt;
    }

    public function setHappenedAt(\DateTimeImmutable $happenedAt): self
    {
        $this->happenedAt = $happenedAt;

        return $this;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function setContact(?Contact $contact): self
    {
        $this->contact = $contact;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return list<float>|null
     */
    public function getEmbedding(): ?array
    {
        return $this->embedding;
    }

    /**
     * @param list<float>|null $embedding
     */
    public function setEmbedding(?array $embedding): self
    {
        $this->embedding = $embedding;

        return $this;
    }

    public function __toString(): string
    {
        return \sprintf('[%s] %s', $this->type, $this->subject);
    }
}
