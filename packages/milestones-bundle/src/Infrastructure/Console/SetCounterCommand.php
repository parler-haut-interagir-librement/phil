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
 * Sets a goal's counter, as a value entered by hand or recounted, and unlocks the automatic milestones it reaches.
 */
#[AsCommand(name: self::NAME, description: "Sets a goal's counter and unlocks the automatic milestones it reaches.")]
final readonly class SetCounterCommand
{
    public const string NAME = 'phil:milestones:set';

    public function __construct(
        private Milestones $milestones,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The goal.')]
        string $goal,
        #[Argument(description: 'The counter value, 0 or more.')]
        string $value,
    ): int {
        // Up to 18 digits: always an integer, the counter's own bounds refuse what is too large.
        if (1 !== preg_match('/^(?:0|[1-9]\d{0,17})$/D', $value)) {
            $io->error(\sprintf('The counter value is a whole number, 0 or more; "%s" is not.', substr($value, 0, 40)));

            return Command::FAILURE;
        }

        try {
            $progress = $this->milestones->set($goal, (int) $value);
        } catch (MilestonesBundleExceptionInterface $milestonesBundleException) {
            $io->error($milestonesBundleException->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('The goal "%s" stands at %d, with %d milestones unlocked.', $goal, $progress->value, \count($progress->unlocked())));

        return Command::SUCCESS;
    }
}
