<?php

namespace App\Command;

use App\Ai\DealDrafter;
use Symfony\AI\Platform\Exception\ValidationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * STEP 8 LESSON — test structured output from the terminal, without the UI.
 *
 *   docker compose exec app php bin/console crm:deal:draft "Acme wants 50k for a warehouse project, close in March"
 *
 * The command ONLY drafts. Nothing is written to the database — the
 * draft has to pass validation and, in the web UI, a human confirmation.
 */
#[AsCommand(
    name: 'crm:deal:draft',
    description: 'Turn a free-text sales note into a validated, typed DealDraft (no database write).',
)]
final class DraftDealCommand extends Command
{
    public function __construct(private readonly DealDrafter $drafter)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('note', InputArgument::REQUIRED, 'Free-text sales note, e.g. "Acme wants 50k ...".');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $note = (string) $input->getArgument('note');

        try {
            $draft = $this->drafter->draft($note);
        } catch (ValidationException $e) {
            // The model returned JSON, but it broke the DTO constraints.
            $io->error('The model answer failed validation — nothing was saved.');
            foreach ($e->getViolations() as $violation) {
                $io->writeln(\sprintf('  • %s: %s', $violation->getPropertyPath(), $violation->getMessage()));
            }

            return Command::FAILURE;
        }

        $io->title('Typed result: '.$draft::class);
        $io->table(['Field', 'Value'], [
            ['title', $draft->title],
            ['company', $draft->company],
            ['value', \sprintf('%.2f EUR', $draft->value)],
            ['stage', $draft->stage],
            ['closeDate', '' !== $draft->closeDate ? $draft->closeDate : '(none)'],
        ]);

        $io->writeln('This is a real PHP object — the next step is mapping it to a Deal entity after confirmation.');

        return Command::SUCCESS;
    }
}
