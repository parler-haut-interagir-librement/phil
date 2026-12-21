<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Infrastructure\Console;

use Override;
use Phil\ShiftsBundle\Application\Hours;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The regular run of the completions: a ShiftCompleted for each volunteer who held a place on a shift ended since the
 * last run.
 */
#[AsCommand(name: 'phil:shifts:completions', description: 'Dispatches a ShiftCompleted for each volunteer who served a shift ended since the last run')]
final class CompletionsCommand extends Command
{
    public function __construct(
        private readonly Hours $hours,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        new SymfonyStyle($input, $output)->success(\sprintf('%d completed.', \count($this->hours->complete())));

        return Command::SUCCESS;
    }
}
