<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Infrastructure\Console;

use Phil\Milestones\Exception\MilestonesExceptionInterface;
use Phil\MilestonesBundle\Application\Exception\MilestonesBundleExceptionInterface;
use Phil\MilestonesBundle\Application\Milestones;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Unlocks a milestone by the administration, reached or not, or takes an unlock back.
 */
#[AsCommand(name: self::NAME, description: 'Unlocks a milestone by the administration, or takes an unlock back.')]
final readonly class UnlockMilestoneCommand
{
    public const string NAME = 'phil:milestones:unlock';

    public function __construct(
        private Milestones $milestones,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The goal.')]
        string $goal,
        #[Argument(description: 'The milestone of the goal.')]
        string $milestone,
        #[Option(description: 'Takes the unlock back instead.')]
        bool $revoke = false,
    ): int {
        try {
            $progress = $revoke ? $this->milestones->revoke($goal, $milestone) : $this->milestones->unlock($goal, $milestone);
        } catch (MilestonesBundleExceptionInterface|MilestonesExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('The milestone "%s" of the goal "%s" is %s.', $milestone, $goal, $progress->unlocks->isUnlocked($milestone) ? 'unlocked' : 'locked'));

        return Command::SUCCESS;
    }
}
