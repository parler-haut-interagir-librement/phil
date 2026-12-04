<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Infrastructure\Console;

use Phil\MilestonesBundle\Application\Exception\MilestonesBundleExceptionInterface;
use Phil\MilestonesBundle\Application\Milestones;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Closes a goal: none of its milestones unlocks any more.
 */
#[AsCommand(name: self::NAME, description: 'Closes a goal: none of its milestones unlocks any more.')]
final readonly class CloseGoalCommand
{
    public const string NAME = 'phil:milestones:close';

    public function __construct(
        private Milestones $milestones,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The goal to close.')]
        string $goal,
    ): int {
        try {
            $this->milestones->close($goal);
        } catch (MilestonesBundleExceptionInterface $milestonesBundleException) {
            $io->error($milestonesBundleException->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('The goal "%s" is closed.', $goal));

        return Command::SUCCESS;
    }
}
