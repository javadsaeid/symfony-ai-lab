<?php

namespace App\Command;

use App\Ai\TextEmbedder;
use App\Repository\ActivityRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * STEP 10 LESSON — the offline half of RAG: embed every activity note
 * once, store the vector in Postgres (pgvector), search later.
 *
 *   docker compose exec ollama ollama pull nomic-embed-text   # once
 *   docker compose exec app php bin/console crm:embed-activities
 *
 * Default: only activities without an embedding are processed
 * (idempotent, safe to re-run after seeding new activities).
 * --force re-embeds everything (after changing the embedding model
 * or the text recipe below).
 */
#[AsCommand(
    name: 'crm:embed-activities',
    description: 'Embed all CRM activity notes into PostgreSQL (pgvector) for semantic search.',
)]
class EmbedActivitiesCommand extends Command
{
    public function __construct(
        private readonly ActivityRepository $activities,
        private readonly TextEmbedder $embedder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Re-embed activities that already have an embedding');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');

        $alreadyEmbedded = array_flip($this->activities->embeddedIds());
        $all = $this->activities->findBy([], ['id' => 'ASC']);

        $io->title(\sprintf('Embedding %d activities with %s', \count($all), TextEmbedder::MODEL));

        $embedded = 0;
        $skipped = 0;
        foreach ($all as $activity) {
            $id = $activity->getId();
            if (!$force && isset($alreadyEmbedded[$id])) {
                ++$skipped;
                continue;
            }

            // Embedding text recipe: subject + who/where + body. Including
            // the contact/company names lets "what did Maria say about…"
            // retrieve by person as well as by topic.
            $contact = $activity->getContact();
            $text = trim(\sprintf(
                "%s\n%s\n%s",
                $activity->getSubject(),
                trim(($contact?->getFullName() ?? '').' at '.($contact?->getCompany()?->getName() ?? '')),
                $activity->getBody(),
            ));

            try {
                $vector = $this->embedder->embed($text);
            } catch (\Throwable $e) {
                $io->error(\sprintf(
                    "Embedding failed for activity #%d: %s\nIs Ollama running and the model pulled?  docker compose exec ollama ollama pull %s",
                    $id,
                    $e->getMessage(),
                    TextEmbedder::MODEL,
                ));

                return Command::FAILURE;
            }

            $this->activities->storeEmbedding($id, $vector);
            ++$embedded;
            $io->writeln(\sprintf('  embedded #%d [%s] %s', $id, $activity->getType(), $activity->getSubject()));
        }

        $io->success(\sprintf('Embedded %d activities, skipped %d already-embedded (use --force to redo). %d dimensions each.', $embedded, $skipped, TextEmbedder::DIMENSIONS));

        return Command::SUCCESS;
    }
}
