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
 * Unlocks the milestones the goals reach without a count: the days come of the goals that count days, the thresholds
 * a changed configuration lowered. A scheduler or a cron job runs it once an hour or so.
 */
#[AsCommand(name: self::NAME, description: 'Unlocks the milestones the goals reach without a count: days come, thresholds lowered.')]
final readonly class AdvanceGoalsCommand
{
    public const string NAME = 'phil:milestones:advance';

    public function __construct(
        private Milestones $milestones,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The goal to advance; every goal when left out.')]
        ?string $goal = null,
    ): int {
        if (null === $goal) {
            $io->success(\sprintf('%d milestones unlocked.', $this->milestones->refreshAll()));

            return Command::SUCCESS;
        }

        try {
            $progress = $this->milestones->refresh($goal);
        } catch (MilestonesBundleExceptionInterface $milestonesBundleException) {
            $io->error($milestonesBundleException->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('The goal "%s" stands at %d, with %d milestones unlocked.', $goal, $progress->value, \count($progress->unlocked())));

        return Command::SUCCESS;
    }
}
