<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Infrastructure\Console;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Milestones\Exception\MilestonesExceptionInterface;
use Phil\Milestones\Milestone;
use Phil\Milestones\Progress;
use Phil\Milestones\Unlock;
use Phil\MilestonesBundle\Application\Exception\MilestonesBundleExceptionInterface;
use Phil\MilestonesBundle\Application\GoalDefinition;
use Phil\MilestonesBundle\Application\Milestones;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shows where a goal stands: its counter, and each milestone with its state, hidden ones included.
 */
#[AsCommand(name: self::NAME, description: 'Shows where a goal stands: its counter and each milestone with its state.')]
final readonly class ShowGoalCommand
{
    public const string NAME = 'phil:milestones:show';

    public function __construct(
        private Milestones $milestones,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The goal.')]
        string $goal,
    ): int {
        try {
            $definition = $this->milestones->goal($goal);
            $progress = $this->milestones->progress($goal);
        } catch (MilestonesBundleExceptionInterface|MilestonesExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->title(\sprintf('%s: %d (%s)%s', $goal, $progress->value, $definition->goal->counter->value, $progress->unlocks->isClosed() ? ', closed' : ''));
        $io->table(
            ['Milestone', 'Label', 'Threshold', 'Unlock', 'Visibility', 'State'],
            array_map(static fn (Milestone $milestone): array => self::row($definition, $progress, $milestone), $definition->goal->milestones),
        );

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private static function row(GoalDefinition $definition, Progress $progress, Milestone $milestone): array
    {
        $unlockedAt = $progress->unlocks->unlockedAt($milestone->id);

        return [
            $milestone->id,
            $definition->label($milestone->id),
            (string) $milestone->threshold,
            $milestone->unlock->value,
            $milestone->visibility->value,
            match (true) {
                $unlockedAt instanceof DateTimeImmutable => 'unlocked '.$unlockedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i').' UTC',
                Unlock::ByAdministration === $milestone->unlock && $milestone->isReachedAt($progress->value) => 'awaiting approval',
                default => 'locked',
            },
        ];
    }
}
