<?php

namespace App\Controller;

use App\Demo\DemoContent;
use App\Repository\ActivityRepository;
use App\Repository\CompanyRepository;
use App\Repository\ContactRepository;
use App\Repository\DealRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Demo landing page: shows live stats from the PostgreSQL CRM and
 * links (with sample questions) into the three demo flows.
 */
final class HomeController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly ContactRepository $contacts,
        private readonly DealRepository $deals,
        private readonly ActivityRepository $activities,
        private readonly Environment $twig,
    ) {
    }

    #[Route('/', name: 'app_home')]
    public function __invoke(): Response
    {
        // Live counts + open pipeline value straight from the database,
        // so the landing page proves the data is real.
        // "Open pipeline" = deals still winnable (not won, not lost).
        $pipeline = $this->deals->pipelineByStage();

        return new Response($this->twig->render('home/index.html.twig', [
            'stats' => [
                'companies' => $this->companies->count([]),
                'contacts' => $this->contacts->count([]),
                'deals' => $this->deals->count([]),
                'activities' => $this->activities->count([]),
                'openPipelineTotal' => array_sum(array_map(
                    static fn (array $row): float => \in_array($row['stage'], ['won', 'lost'], true)
                        ? 0.0
                        : (float) $row['total'],
                    $pipeline,
                )),
            ],
            'questions' => DemoContent::QUESTIONS,
        ]));
    }
}
