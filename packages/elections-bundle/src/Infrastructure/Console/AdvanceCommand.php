<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Infrastructure\Console;

use Phil\ElectionsBundle\Application\ElectionCycle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Scheduled every minute or so: an election opens its nominations, its primary and its ballot no later than one run
 * after their date. Two runs at once move each election once. It writes a count only.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class AdvanceCommand
{
    public const string NAME = 'phil:elections:advance';

    public const string DESCRIPTION = 'Moves the elections whose next phase is due along their schedule';

    public function __construct(
        private ElectionCycle $cycle,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'How many elections at most: 1 to 200.')]
        int $limit = ElectionCycle::DEFAULT_RUN,
    ): int {
        $output->writeln(\sprintf('%d elections moved.', $this->cycle->run($limit)));

        return Command::SUCCESS;
    }
}
