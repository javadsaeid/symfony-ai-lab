<?php

namespace App\Entity;

use App\Repository\CompanyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * STEP 5 LESSON — What is an "entity"?
 *
 * An entity is a PHP class that maps 1:1 to a database table.
 * Doctrine (the ORM = Object-Relational Mapper) reads these attributes
 * and generates BOTH:
 *   - the SQL CREATE TABLE (via migrations), and
 *   - the glue that converts table rows ↔ PHP objects.
 *
 * You never write SQL for basic CRUD — you work with objects:
 *   $company->getName();            // SELECT name FROM company WHERE id = ?
 *   $repo->save($company, true);    // INSERT INTO company (...)
 *
 * CRM domain rule: a Company has many Contacts and many Deals.
 */
#[ORM\Entity(repositoryClass: CompanyRepository::class)]
#[ORM\Table(name: 'company')]           # explicit table name (default: class name)
class Company
{
    #[ORM\Id]                            # primary key
    #[ORM\GeneratedValue]               # PostgreSQL: GENERATED ... AS IDENTITY
    #[ORM\Column]                        # int8 by default for an integer id
    private ?int $id = null;

    #[ORM\Column(length: 120)]           # VARCHAR(120) — indexed lookups by name
    private string $name = '';

    #[ORM\Column(length: 80, nullable: true)]   # nullable = column allows NULL
    private ?string $industry = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $website = null;

    /**
     * @var Collection<int, Contact>
     *
     * One company → many contacts. The inverse side of the relation:
     * it only holds the array in memory, the FK lives on the contact table.
     */
    #[ORM\OneToMany(mappedBy: 'company', targetEntity: Contact::class, orphanRemoval: true)]
    private Collection $contacts;

    /**
     * @var Collection<int, Deal>
     * One company → many deals (same pattern as contacts).
     */
    #[ORM\OneToMany(mappedBy: 'company', targetEntity: Deal::class, orphanRemoval: true)]
    private Collection $deals;

    #[ORM\Column]                        # datetime_immutable: DateTimeImmutable
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->contacts = new ArrayCollection();   // Doctrine collections, not arrays
        $this->deals = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;                    // fluent setters: $c->setName('X')->setIndustry('Y');
    }

    public function getIndustry(): ?string
    {
        return $this->industry;
    }

    public function setIndustry(?string $industry): self
    {
        $this->industry = $industry;

        return $this;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function setWebsite(?string $website): self
    {
        $this->website = $website;

        return $this;
    }

    /** @return Collection<int, Contact> */
    public function getContacts(): Collection
    {
        return $this->contacts;
    }

    public function addContact(Contact $contact): self
    {
        if (!$this->contacts->contains($contact)) {
            $this->contacts->add($contact);
            $contact->setCompany($this);   // keep BOTH sides of the relation in sync
        }

        return $this;
    }

    /** @return Collection<int, Deal> */
    public function getDeals(): Collection
    {
        return $this->deals;
    }

    public function addDeal(Deal $deal): self
    {
        if (!$this->deals->contains($deal)) {
            $this->deals->add($deal);
            $deal->setCompany($this);
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Handy for AI answers: everything the model needs in one string.
     * (Used later by the CRM tools in Step 7.)
     */
    public function __toString(): string
    {
        return \sprintf('%s (%s)', $this->name, $this->industry ?? 'n/a');
    }
}
