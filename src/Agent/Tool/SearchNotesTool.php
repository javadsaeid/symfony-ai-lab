<?php

namespace App\Agent\Tool;

use App\Ai\TextEmbedder;
use App\Repository\ActivityRepository;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * STEP 10 LESSON — semantic ("meaning") search over CRM notes.
 *
 * The chat tools so far either aggregated (pipeline_summary) or
 * fetched by name (company_profile). Neither can answer "what did we
 * discuss about discounts?" when the exact words vary. This tool
 * embeds the question, then asks PostgreSQL (pgvector) for the
 * activities whose embedding is closest — by cosine distance — to
 * the question vector, and hands those notes back as text.
 *
 * Embedding is a separate, offline step (`crm:embed-activities`);
 * searching before anything was embedded returns instructions,
 * not a stack trace.
 */
#[AsTool(
    name: 'search_crm_notes',
    description: 'Semantic search over CRM activity notes (calls, emails, meetings, notes). Embeds the query and returns the most similar activities with contact, company, date and body. Use for ANY question about what was discussed, said, promised or worried about — e.g. "what did we discuss about discounts?", "find notes about delivery problems", "what is Maria worried about?"',
)]
class SearchNotesTool
{
    public function __construct(
        private readonly ActivityRepository $activities,
        private readonly TextEmbedder $embedder,
    ) {
    }

    public function __invoke(string $query, int $limit = 3): string
    {
        $query = trim($query);
        if ('' === $query) {
            return 'The search query is empty. Ask again with a topic, e.g. "discount" or "delivery problems".';
        }

        $limit = max(1, min(5, $limit));

        if (!$this->activities->hasEmbeddings()) {
            return \sprintf(
                'No activity embeddings exist yet, so semantic search cannot run. Tell the user to run: docker compose exec app php bin/console crm:embed-activities (after: docker compose exec ollama ollama pull %s).',
                TextEmbedder::MODEL,
            );
        }

        try {
            $vector = $this->embedder->embed($query);
        } catch (\Throwable $e) {
            return \sprintf(
                'Semantic search is unavailable right now: %s. Check that Ollama is running and the embedding model is pulled (docker compose exec ollama ollama pull %s).',
                $e->getMessage(),
                TextEmbedder::MODEL,
            );
        }

        $rows = $this->activities->findSimilarByEmbedding($vector, $limit);
        if ([] === $rows) {
            return \sprintf('No embedded CRM notes matched "%s".', $query);
        }

        $lines = [\sprintf('CRM NOTES most similar to "%s" (best first):', $query)];
        foreach ($rows as $row) {
            $lines[] = \sprintf(
                "- [%s] %s (%s %s, %s, %s) [distance %s]\n%s",
                $row['type'],
                $row['subject'],
                $row['first_name'],
                $row['last_name'],
                $row['company_name'],
                substr((string) $row['happened_at'], 0, 10),
                number_format((float) $row['distance'], 4, '.', ''),
                $row['body'],
            );
        }

        return implode("\n", $lines);
    }
}
