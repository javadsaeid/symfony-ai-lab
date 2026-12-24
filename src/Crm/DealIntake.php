<?php

namespace App\Crm;

use App\Ai\DealDraft;
use App\Entity\Company;
use App\Entity\Deal;
use App\Entity\DealStageChange;
use App\Repository\CompanyRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * STEP 8 LESSON — the ONLY place where an AI draft becomes a database row.
 *
 * Keeping the "write" logic in one small service means:
 *  - controllers stay thin (HTTP in, JSON out)
 *  - the rule "drafts must be validated before reaching here" is easy to
 *    see: save() accepts a DealDraft, and every caller validates it first
 *
 * Two real CRM behaviours happen here:
 *  1. Company resolution — if the draft names a company that already
 *     exists (case-insensitive), attach the deal to it. Otherwise create
 *     a minimal Company row so the FK constraint is satisfied.
 *  2. Doctrine unit of work — persist() SCHEDULES the INSERT, flush()
 *     actually sends it to PostgreSQL inside a transaction.
 */
final class DealIntake
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CompanyRepository $companies,
    ) {
    }

    public function save(DealDraft $draft): Deal
    {
        // toArray() converts AI-friendly values into Doctrine formats
        // ("50000.00" for NUMERIC(10,2), ?DateTimeImmutable for DATE).
        $data = $draft->toArray();

        $company = $this->resolveCompany($data['company']);

        $deal = (new Deal())
            ->setTitle($data['title'])
            ->setValue($data['value'])
            ->setStage($data['stage'])               // setter rejects unknown stages too
            ->setExpectedCloseDate($data['closeDate']);

        // addDeal() adds to the company's collection AND sets deal.company.
        $company->addDeal($deal);

        // Open the deal's stage log with its creation entry (source: intake).
        $deal->addStageChange(
            (new DealStageChange())
                ->setFromStage(null)
                ->setToStage($data['stage'])
                ->setSource('intake'),
        );

        $this->em->persist($deal);                   // schedule the INSERT
        $this->em->flush();                          // execute it now, returns the generated id

        return $deal;
    }

    private function resolveCompany(string $name): Company
    {
        $name = trim($name);
        $company = $this->companies->findOneByName($name);

        if (null !== $company) {
            return $company;
        }

        // Unknown company: create a minimal row. Later the rep can enrich
        // industry/website on the company page.
        $company = (new Company())->setName($name);
        $this->em->persist($company);

        return $company;
    }
}
