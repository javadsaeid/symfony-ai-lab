<?php

namespace App\Entity;

use App\Repository\DealStageChangeRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One entry in a deal's stage log ("the loop of a deal").
 *
 * Every application-level stage transition writes one row:
 *  - creation (seed / AI intake): fromStage = null, toStage = initial stage
 *  - quick-edit in the UI:         fromStage = old,  toStage = new
 *
 * Direct SQL updates bypass this log (nothing in the database can
 * see them) — the log is only as complete as the paths that write
 * through PHP. There is intentionally no transition rule: any
 * from → to pair of valid stages may be recorded.
 */
#[ORM\Entity(repositoryClass: DealStageChangeRepository::class)]
#[ORM\Table(name: 'deal_stage_change')]
class DealStageChange
{
    public const SOURCES = ['seed', 'intake', 'manual'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Owning side: deal_stage_change.deal_id foreign key.
     * Deleting a deal deletes its log in SQL (CASCADE).
     */
    #[ORM\ManyToOne(targetEntity: Deal::class, inversedBy: 'stageChanges')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Deal $deal = null;

    #[ORM\Column(length: 20, nullable: true)]   # null = deal creation
    private ?string $fromStage = null;

    #[ORM\Column(length: 20)]
    private string $toStage = '';

    #[ORM\Column(length: 20)]                   # seed | intake | manual
    private string $source = 'manual';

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

    public function getDeal(): ?Deal
    {
        return $this->deal;
    }

    public function setDeal(?Deal $deal): self
    {
        $this->deal = $deal;

        return $this;
    }

    public function getFromStage(): ?string
    {
        return $this->fromStage;
    }

    public function setFromStage(?string $fromStage): self
    {
        if (null !== $fromStage) {
            $this->assertValidStage($fromStage);
        }
        $this->fromStage = $fromStage;

        return $this;
    }

    public function getToStage(): string
    {
        return $this->toStage;
    }

    public function setToStage(string $toStage): self
    {
        $this->assertValidStage($toStage);
        $this->toStage = $toStage;

        return $this;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function setSource(string $source): self
    {
        if (!\in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown source "%s". Allowed: %s', $source, implode(', ', self::SOURCES)
            ));
        }
        $this->source = $source;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): self
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /** "lead → proposal" — or "(created) → lead" for the opening entry. */
    public function label(): string
    {
        return \sprintf('%s → %s', $this->fromStage ?? '(created)', $this->toStage);
    }

    private function assertValidStage(string $stage): void
    {
        if (!\in_array($stage, Deal::STAGES, true)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown stage "%s". Allowed: %s', $stage, implode(', ', Deal::STAGES)
            ));
        }
    }
}
