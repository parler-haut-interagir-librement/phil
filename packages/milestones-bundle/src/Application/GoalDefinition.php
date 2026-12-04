<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application;

use DateTimeImmutable;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\MilestonesBundle\Application\Exception\InvalidGoalDefinition;

/**
 * A goal as the application defines it: the goal of `phil/milestones`, the first instant of a goal that counts days,
 * and the label shown for each milestone.
 */
final readonly class GoalDefinition
{
    /** The longest milestone label, in characters. */
    public const int MAX_LABEL_LENGTH = 200;

    /** @var array<string, string> */
    public array $labels;

    /**
     * @param array<string, string> $labels the label of each milestone, by milestone identifier; a milestone without
     *                                      one is shown by its identifier
     *
     * @throws InvalidGoalDefinition when a goal that counts days has no start, another goal has one, or a label names
     *                               no milestone of the goal or is empty or too long
     */
    public function __construct(
        public Goal $goal,
        public ?DateTimeImmutable $start = null,
        array $labels = [],
    ) {
        if ((CounterKind::Day === $goal->counter) !== $start instanceof DateTimeImmutable) {
            throw InvalidGoalDefinition::because(\sprintf('The goal "%s" counts %s: it %s.', $goal->id, $goal->counter->value, CounterKind::Day === $goal->counter ? 'needs a start' : 'takes no start'));
        }

        foreach ($labels as $milestoneId => $label) {
            if (!$goal->has($milestoneId)) {
                throw InvalidGoalDefinition::because(\sprintf('The goal "%s" holds no milestone "%s" to label.', $goal->id, $milestoneId));
            }

            if ('' === trim($label) || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
                throw InvalidGoalDefinition::because(\sprintf('The label of the milestone "%s" holds 1 to %d characters.', $milestoneId, self::MAX_LABEL_LENGTH));
            }
        }

        $this->labels = $labels;
    }

    public function id(): string
    {
        return $this->goal->id;
    }

    public function countsDays(): bool
    {
        return CounterKind::Day === $this->goal->counter;
    }

    /**
     * The label of a milestone, or its identifier when it has none.
     */
    public function label(string $milestoneId): string
    {
        return $this->labels[$milestoneId] ?? $milestoneId;
    }
}
