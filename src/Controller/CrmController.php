<?php

namespace App\Controller;

use App\Demo\DemoContent;
use App\Entity\Company;
use App\Entity\Contact;
use App\Entity\Deal;
use App\Repository\ActivityRepository;
use App\Repository\CompanyRepository;
use App\Repository\ContactRepository;
use App\Repository\DealRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * STEP 6 LESSON — reading real database rows in a controller.
 *
 * The flow for every page:
 *   1. A repository runs a query  → Doctrine hydrates rows into entities
 *   2. The controller passes entities to Twig
 *   3. Twig renders them (escaping output automatically = XSS protection)
 *
 * Dependency injection: the constructor type-hints tell Symfony's
 * service container WHICH services to hand us — no `new` anywhere.
 */
final class CrmController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly ContactRepository $contacts,
        private readonly DealRepository $deals,
        private readonly ActivityRepository $activities,
        private readonly Environment $twig,
    ) {
    }

    /**
     * Dashboard: sales pipeline (aggregate SQL) + company list.
     */
    #[Route('/crm', name: 'app_crm')]
    public function dashboard(): Response
    {
        // pipelineByStage() runs ONE aggregate query:
        //   SELECT stage, COUNT(*), SUM(value) FROM deal GROUP BY stage
        $pipeline = $this->deals->pipelineByStage();

        // Latest deals, newest first (all stages — the stage badge shows
        // which ones are won/lost). The AI's "open only" view lives in
        // DealRepository::openPipelineForAi().
        $openDeals = $this->deals->findLatest(10);

        return new Response($this->twig->render('crm/dashboard.html.twig', [
            'pipeline' => $pipeline,
            'deals' => $openDeals,
            'companies' => $this->companies->findAll(),   // all Company entities
            'stages' => Deal::STAGES,                     // for the Step 8 draft form
            'exampleNote' => DemoContent::EXAMPLE_NOTE,   // demo helper button
        ]));
    }

    /**
     * Company detail: profile + contacts + deals + activity timeline.
     * The {id} placeholder in the route becomes the $id argument.
     */
    #[Route('/crm/company/{id}', name: 'app_crm_company', requirements: ['id' => '\d+'])]
    public function company(int $id): Response
    {
        $company = $this->companies->find($id);           // SELECT ... WHERE id = ?
        if (null === $company) {
            throw new NotFoundHttpException('Company not found.');  // → 404 page
        }

        return new Response($this->twig->render('crm/company.html.twig', [
            'company' => $company,
            'contacts' => $this->contacts->findByCompany($id),
            'deals' => $company->getDeals()->toArray(),
            'activities' => $this->activities->timelineForAi($id),  // shared with the AI tool
        ]));
    }

    /**
     * Contact detail: profile + timeline of calls/emails/meetings.
     */
    #[Route('/crm/contact/{id}', name: 'app_crm_contact', requirements: ['id' => '\d+'])]
    public function contact(int $id): Response
    {
        $contact = $this->contacts->find($id);
        if (!$contact instanceof Contact) {
            throw new NotFoundHttpException('Contact not found.');
        }

        return new Response($this->twig->render('crm/contact.html.twig', [
            'contact' => $contact,
            'activities' => $this->activities->findRecentByContact($id),
        ]));
    }
}
