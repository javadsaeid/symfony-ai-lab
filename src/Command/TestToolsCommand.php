<?php

namespace App\Command;

use Symfony\AI\Agent\Toolbox\FaultTolerantToolbox;
use Symfony\AI\Agent\Toolbox\ToolboxInterface;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Service\Attribute\Autowire;

/**
 * STEP 7 LESSON — test your tools BEFORE blaming the model.
 *
 * Usage:  docker compose exec app php bin/console ai:tools:test
 *
 * This command drives the agent's toolbox directly: it builds the same
 * ToolCall objects the MODEL would produce and executes them. That way you
 * can prove three things independently:
 *
 *   1. wiring    — the tools are registered on the agent's toolbox
 *   2. data      — the Doctrine queries really hit the crm database
 *   3. formatting— the text handed back to the model is readable
 *
 * If this works but the agent gives a bad answer, the problem is the
 * prompt/model — not your tool.
 */
#[AsCommand(
    name: 'ai:tools:test',
    description: 'Execute the agent tools directly (no model) to verify wiring, SQL and output.',
)]
class TestToolsCommand extends Command
{
    public function __construct(
        // The same toolbox the "default" agent uses (fault-tolerant wrapper:
        // a broken tool returns an error string instead of crashing).
        #[Autowire(service: 'ai.fault_tolerant_toolbox.default')]
        private readonly FaultTolerantToolbox $toolbox,
        // The INNER toolbox: swallows nothing — used with -v to see the
        // real exception behind a failed tool call.
        #[Autowire(service: 'ai.fault_tolerant_toolbox.default.inner')]
        private readonly ToolboxInterface $strictToolbox,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // -v → strict mode: let exceptions bubble up so we can debug them
        $active = $output->isVerbose() ? $this->strictToolbox : $this->toolbox;

        // ---------- 1. What is registered? ----------
        $io->title('Tools registered on the default agent');
        foreach ($active->getTools() as $tool) {
            $io->writeln(\sprintf('  • <info>%s</info> — %s', $tool->getName(), $tool->getDescription()));
        }

        // ---------- 2. Execute them like the model would ----------
        $demoCalls = [
            // no arguments
            new ToolCall(id: 'test-1', name: 'pipeline_summary', arguments: []),
            // arguments exactly as the model would emit them
            new ToolCall(id: 'test-2', name: 'find_companies', arguments: ['query' => 'acme']),
            new ToolCall(id: 'test-3', name: 'company_profile', arguments: ['company' => 'acme']),
            // Step 10: semantic search (helpful instruction until crm:embed-activities ran)
            new ToolCall(id: 'test-4', name: 'search_crm_notes', arguments: ['query' => 'discount and CFO decision', 'limit' => 2]),
            // an error path: unknown tool name → fault-tolerant message
            new ToolCall(id: 'test-5', name: 'does_not_exist', arguments: []),
        ];

        foreach ($demoCalls as $toolCall) {
            $io->title(\sprintf('execute(%s) %s', $toolCall->getName(), json_encode($toolCall->getArguments())));
            $result = $active->execute($toolCall);
            $io->writeln((string) $result->getResult());
        }

        $io->success('All tool calls executed — the model is the only missing piece.');

        return Command::SUCCESS;
    }
}
