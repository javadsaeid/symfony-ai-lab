<?php

namespace App\Entity;

use App\Repository\DealRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * A sales opportunity — the heart of a CRM.
 *
 * Notable columns for AI work later:
 *  - `stage`  : a plain string pipeline stage, locked to STAGES. Since
 *               Step 8 the model fills a DealDraft (structured output)
 *               whose `stage` is an enum of these same values.
 *  - `value`  : money. Doctrine maps PHP float → NUMERIC(10,2) with
 *               #[ORM\Column(type: Types::FLOAT)] avoided on purpose:
 *               floats are unsafe for money, we use decimal instead.
 */
#[ORM\Entity(repositoryClass: DealRepository::class)]
#[ORM\Table(name: 'deal')]
class Deal
{
    /**
     * Pipeline stages — a simple string enum (PHP 8.1 backed enums would
     * also work; strings keep the lesson focused on Doctrine basics).
     */
    public const STAGES = ['lead', 'qualified', 'proposal', 'won', 'lost'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 140)]
    private string $title = '';

    /**
     * NUMERIC(10,2): exact decimal arithmetic — 10 digits total,
     * 2 after the decimal point. No floating point rounding errors.
     */
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $value = '0.00';

    #[ORM\Column(length: 20)]             # one of STAGES: lead|qualified|proposal|won|lost
    private string $stage = 'lead';

    #[ORM\Column(type: 'date_immutable', nullable: true)]   # DATE (no time)
    private ?\DateTimeImmutable $expectedCloseDate = null;

    /**
     * Owning side: deal.company_id foreign key.
     */
    #[ORM\ManyToOne(targetEntity: Company::class, inversedBy: 'deals')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Company $company = null;

    /**
     * Optional: which person this deal is with (null for early-stage leads).
     */
    #[ORM\ManyToOne(targetEntity: Contact::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Contact $contact = null;

    /**
     * Inverse side of DealStageChange::$deal — the deal's stage log
     * ("the loop of the deal"), oldest entry first when read via
     * DealStageChangeRepository.
     *
     * @var Collection<int, DealStageChange>
     */
    #[ORM\OneToMany(mappedBy: 'deal', targetEntity: DealStageChange::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $stageChanges;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->stageChanges = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /** @return string decimal as string — exact, safe to cast when displaying */
    public function getValue(): string
    {
        return $this->value;
    }

    public function setValue(string $value): self
    {
        $this->value = $value;

        return $this;
    }

    public function getStage(): string
    {
        return $this->stage;
    }

    public function setStage(string $stage): self
    {
        if (!\in_array($stage, self::STAGES, true)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown stage "%s". Allowed: %s', $stage, implode(', ', self::STAGES)
            ));
        }
        $this->stage = $stage;

        return $this;
    }

    public function getExpectedCloseDate(): ?\DateTimeImmutable
    {
        return $this->expectedCloseDate;
    }

    public function setExpectedCloseDate(?\DateTimeImmutable $date): self
    {
        $this->expectedCloseDate = $date;

        return $this;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function setCompany(?Company $company): self
    {
        $this->company = $company;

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
     * @return Collection<int, DealStageChange>
     */
    public function getStageChanges(): Collection
    {
        return $this->stageChanges;
    }

    public function addStageChange(DealStageChange $change): self
    {
        if (!$this->stageChanges->contains($change)) {
            $this->stageChanges->add($change);
            $change->setDeal($this);   // keep the owning side in sync
        }

        return $this;
    }

    public function removeStageChange(DealStageChange $change): self
    {
        if ($this->stageChanges->removeElement($change) && $change->getDeal() === $this) {
            $change->setDeal(null);
        }

        return $this;
    }

    public function __toString(): string
    {
        return \sprintf('%s [%s] €%s', $this->title, $this->stage, $this->value);
    }
}
