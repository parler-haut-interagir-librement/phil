<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application;

use DateInvalidTimeZoneException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Visibility;
use Phil\MilestonesBundle\Application\Contract\GoalCatalogInterface;
use Phil\MilestonesBundle\Application\Exception\InvalidGoalDefinition;

/**
 * The goals of the bundle's configuration, built once when the service is: a worker reads them from memory for every
 * request after.
 *
 * @phpstan-type MilestoneConfig array{id: string, threshold: int, unlock: string, visibility: string, reward_term: string, label: ?string}
 * @phpstan-type GoalConfig array{counter: string, start: ?string, timezone: string, milestones: list<MilestoneConfig>}
 */
final readonly class ConfiguredGoalCatalog implements GoalCatalogInterface
{
    /** The most goals one configuration defines. */
    public const int MAX_GOALS = 1_000;

    /** @var array<string, GoalDefinition> */
    private array $goals;

    /**
     * @param array<string, GoalConfig> $goals the goals, by identifier, as the configuration gives them
     *
     * @throws InvalidGoalDefinition when there are too many goals, or one is wrong
     */
    public function __construct(array $goals)
    {
        if (\count($goals) > self::MAX_GOALS) {
            throw InvalidGoalDefinition::because(\sprintf('The configuration defines at most %d goals.', self::MAX_GOALS));
        }

        $definitions = [];

        foreach ($goals as $id => $goal) {
            $definitions[$id] = $this->definition($id, $goal);
        }

        $this->goals = $definitions;
    }

    #[Override]
    public function get(string $goalId): ?GoalDefinition
    {
        return $this->goals[$goalId] ?? null;
    }

    #[Override]
    public function all(): iterable
    {
        return array_values($this->goals);
    }

    /**
     * @param GoalConfig $goal
     */
    private function definition(string $id, array $goal): GoalDefinition
    {
        $milestones = [];
        $labels = [];

        foreach ($goal['milestones'] as $milestone) {
            $milestones[] = new Milestone(
                $milestone['id'],
                $milestone['threshold'],
                Unlock::from($milestone['unlock']),
                Visibility::from($milestone['visibility']),
                RewardTerm::from($milestone['reward_term']),
            );

            if (null !== $milestone['label']) {
                $labels[$milestone['id']] = $milestone['label'];
            }
        }

        return new GoalDefinition(
            new Goal($id, CounterKind::from($goal['counter']), $milestones),
            null === $goal['start'] ? null : $this->start($id, $goal['start'], $goal['timezone']),
            $labels,
        );
    }

    private function start(string $id, string $start, string $timezone): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($start, new DateTimeZone($timezone));
        } catch (DateInvalidTimeZoneException|DateMalformedStringException $exception) {
            throw new InvalidGoalDefinition(\sprintf('The start of the goal "%s" is not a date in a time zone: %s', $id, $exception->getMessage()), 0, $exception);
        }
    }
}
