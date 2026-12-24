<?php

namespace App\Controller;

use App\Demo\DemoContent;
use App\Entity\Company;
use App\Entity\Contact;
use App\Entity\Deal;
use App\Entity\DealStageChange;
use App\Repository\ActivityRepository;
use App\Repository\CompanyRepository;
use App\Repository\ContactRepository;
use App\Repository\DealRepository;
use App\Repository\DealStageChangeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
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
        private readonly EntityManagerInterface $em,
        private readonly DealStageChangeRepository $stageChanges,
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

        // Largest stage total — the pipeline bar chart scales to it.
        $pipelineMax = [] === $pipeline
            ? 1.0
            : (max(array_map(static fn (array $row): float => $row['total'], $pipeline)) ?: 1.0);

        return new Response($this->twig->render('crm/dashboard.html.twig', [
            'pipeline' => $pipeline,
            'pipelineMax' => $pipelineMax,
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

        $deals = $company->getDeals()->toArray();

        return new Response($this->twig->render('crm/company.html.twig', [
            'company' => $company,
            'contacts' => $this->contacts->findByCompany($id),
            'deals' => $deals,
            'stages' => Deal::STAGES,                     // for the stage quick-edit forms
            'stageHistory' => $this->stageChanges->findByDealIds(   // the loop of each deal
                array_map(static fn (Deal $deal): int => $deal->getId(), $deals),
            ),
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

    /**
     * Stage quick-edit (the one manual UPDATE in the UI).
     *
     * The <select> only offers Deal::STAGES, but a tampered request can
     * send anything — so the entity setter is the real gatekeeper: it
     * throws on unknown stages, which we surface as a plain 422.
     * There is deliberately no transition rule (lead → won is allowed);
     * every real change is appended to the deal's stage log
     * (DealStageChange, source "manual") — see 0.md §5.
     * No CSRF token, like the other JSON/form endpoints: local demo
     * with no auth — see 0.md §8 before exposing this anywhere.
     */
    #[Route('/crm/deal/{id}/stage', name: 'app_crm_deal_stage', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function updateDealStage(int $id, Request $request): Response
    {
        $deal = $this->deals->find($id);
        if (null === $deal) {
            throw new NotFoundHttpException('Deal not found.');
        }

        $fromStage = $deal->getStage();

        try {
            $deal->setStage(trim((string) $request->request->get('stage', '')));
        } catch (\InvalidArgumentException $e) {
            return new Response($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Log the transition in the deal's loop — but only a real
        // change: re-submitting the current stage writes no entry.
        if ($fromStage !== $deal->getStage()) {
            $deal->addStageChange(
                (new DealStageChange())
                    ->setFromStage($fromStage)
                    ->setToStage($deal->getStage())
                    ->setSource('manual'),
            );
        }

        $this->em->flush();

        // Back to wherever the form was submitted (dashboard or company
        // page), falling back to the dashboard. Only local /crm paths
        // are honoured — never redirect to an arbitrary Referer URL.
        $path = parse_url((string) $request->headers->get('referer', ''), \PHP_URL_PATH);
        if (!\is_string($path) || (!str_starts_with($path, '/crm'))) {
            $path = '/crm';
        }

        return new RedirectResponse($path);
    }
}
