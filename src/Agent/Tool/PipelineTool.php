<?php

namespace App\Agent\Tool;

use App\Repository\DealRepository;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * STEP 7 LESSON — an AI tool backed by a REAL database query.
 *
 * This is the same pattern as OrderStatusTool, but instead of a fake
 * array we inject a Doctrine repository and read the actual `deal` table.
 *
 * The tool's whole job: turn rows into a compact TEXT the model can read.
 * Models answer better from short, well-structured text than from raw JSON.
 */
#[AsTool(
    name: 'pipeline_summary',
    description: 'Returns the current sales pipeline: how many deals and how much money '
        .'is in each stage (lead, qualified, proposal, won, lost), followed by the list of '
        .'open deals (not won, not lost) with their company and value. '
        .'Use it for ANY question about sales, revenue, deals, pipeline or "what is stuck".',
)]
final class PipelineTool
{
    // Constructor injection: the service container hands us the repository.
    public function __construct(private readonly DealRepository $deals)
    {
    }

    public function __invoke(): string
    {
        $lines = ['SALES PIPELINE BY STAGE'];

        foreach ($this->deals->pipelineByStage() as $row) {
            $lines[] = \sprintf(
                '- %s: %d deal(s), €%s',
                $row['stage'],
                $row['cnt'],
                number_format($row['total'], 2, '.', ''),   // 48000.00, not 48.000
            );
        }

        $lines[] = '';
        $lines[] = 'OPEN DEALS (still winnable):';

        $open = $this->deals->openPipelineForAi();
        foreach ($open as $deal) {
            $lines[] = '- '.$deal;
        }

        if (!$open) {
            $lines[] = '- none';
        }

        // Plain text with newlines: survives the model round-trip best.
        return implode("\n", $lines);
    }
}
