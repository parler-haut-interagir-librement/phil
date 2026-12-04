<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application;

use Closure;
use DateTimeImmutable;
use Phil\Milestones\Advance;
use Phil\Milestones\Counter;
use Phil\Milestones\Exception\InvalidUnlock;
use Phil\Milestones\Progress;
use Phil\MilestonesBundle\Application\Contract\GoalCatalogInterface;
use Phil\MilestonesBundle\Application\Exception\CounterRefused;
use Phil\MilestonesBundle\Application\Exception\UnknownGoal;
use Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface;
use Phil\MilestonesBundle\Domain\Event\GoalClosed;
use Phil\MilestonesBundle\Domain\Event\MilestoneRevoked;
use Phil\MilestonesBundle\Domain\ValueObject\GoalState;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The goals of the application and their counters. Each change runs under the goal's lock: it reads the counter and
 * the unlocks, decides, and saves, before another request on the same goal reads anything; two counts at once both
 * count, and a milestone unlocks once. The events go out once the change is saved, and carry identifiers only:
 * `MilestoneUnlocked` of `phil/milestones`, `MilestoneRevoked` and `GoalClosed`.
 *
 * A goal that counts days reads its counter from the clock: `refresh()` unlocks the milestones of the days come, and
 * the command `phil:milestones:advance` refreshes every goal.
 */
final readonly class Milestones
{
    /** The highest counter value: a thousand million million, far from the end of a 64-bit integer. */
    public const int MAX_VALUE = 1_000_000_000_000_000;

    public function __construct(
        private GoalCatalogInterface $goals,
        private GoalStateRepositoryInterface $states,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @throws UnknownGoal when no goal bears the identifier
     */
    public function goal(string $goalId): GoalDefinition
    {
        return $this->goals->get($goalId) ?? throw UnknownGoal::named($goalId);
    }

    /**
     * Where the goal stands, without changing it: a goal that counts days shows today's day, and the milestones the
     * last refresh unlocked.
     *
     * @throws UnknownGoal   when no goal bears the identifier
     * @throws InvalidUnlock when the stored unlocks are damaged
     */
    public function progress(string $goalId): Progress
    {
        $goal = $this->goal($goalId);
        $state = $this->states->state($goal->id());

        return $goal->goal->progress($this->valueOf($goal, $state, $this->clock->now()), $state->unlocks);
    }

    /**
     * Adds to the goal's counter, or takes away below 0, and unlocks the automatic milestones reached. A closed goal
     * still counts, but unlocks nothing.
     *
     * @throws UnknownGoal    when no goal bears the identifier
     * @throws CounterRefused when the goal counts days, the count is 0, or the counter would leave its bounds
     */
    public function add(string $goalId, int $by): Progress
    {
        $goal = $this->goal($goalId);

        if (0 === $by) {
            throw CounterRefused::nothing($goal->id());
        }

        return $this->count($goal, static fn (GoalState $state): int => $state->value + $by);
    }

    /**
     * Sets the goal's counter, as a value entered by hand or recounted from the application's records: setting the
     * same value twice changes nothing. A counter set lower locks nothing again.
     *
     * @throws UnknownGoal    when no goal bears the identifier
     * @throws CounterRefused when the goal counts days, or the value is out of bounds
     */
    public function set(string $goalId, int $value): Progress
    {
        return $this->count($this->goal($goalId), static fn (): int => $value);
    }

    /**
     * Unlocks the automatic milestones the counter reaches: those of the days come for a goal that counts days, those
     * a changed configuration lowered for the others.
     *
     * @throws UnknownGoal when no goal bears the identifier
     */
    public function refresh(string $goalId): Progress
    {
        $goal = $this->goal($goalId);

        return $this->change($goal, fn (GoalState $state, DateTimeImmutable $now): array => $this->advance($goal, $this->valueOf($goal, $state, $now), $state, $now));
    }

    /**
     * Refreshes every goal of the catalogue.
     *
     * @return int how many milestones unlocked
     */
    public function refreshAll(): int
    {
        $unlocked = 0;

        foreach ($this->goals->all() as $goal) {
            $before = \count($this->states->state($goal->id())->unlocks);
            $unlocked += \count($this->refresh($goal->id())->unlocks) - $before;
        }

        return $unlocked;
    }

    /**
     * Unlocks a milestone by the administration, reached or not; one already unlocked keeps its first date. The right
     * to do it is the application's to check.
     *
     * @throws UnknownGoal   when no goal bears the identifier
     * @throws InvalidUnlock when the goal holds no such milestone, or is closed
     */
    public function unlock(string $goalId, string $milestoneId): Progress
    {
        $goal = $this->goal($goalId);

        return $this->change($goal, static fn (GoalState $state, DateTimeImmutable $now): array => self::advanced($state->value, $goal->goal->unlock($milestoneId, $state->unlocks, $now)));
    }

    /**
     * Takes an unlock back. An automatic milestone the counter still reaches unlocks again at the goal's next change.
     *
     * @throws UnknownGoal   when no goal bears the identifier
     * @throws InvalidUnlock when the goal holds no such milestone
     */
    public function revoke(string $goalId, string $milestoneId): Progress
    {
        $goal = $this->goal($goalId);
        $milestone = $goal->goal->milestone($milestoneId);

        return $this->change($goal, static function (GoalState $state) use ($goal, $milestone): array {
            if (!$state->unlocks->isUnlocked($milestone->id)) {
                return [$state, []];
            }

            return [new GoalState($state->value, $state->unlocks->without($milestone->id)), [new MilestoneRevoked($goal->id(), $milestone->id)]];
        });
    }

    /**
     * Closes the goal: none of its milestones unlocks any more. Closing a closed goal keeps its first date.
     *
     * @throws UnknownGoal when no goal bears the identifier
     */
    public function close(string $goalId): Progress
    {
        $goal = $this->goal($goalId);

        return $this->change($goal, static function (GoalState $state, DateTimeImmutable $now) use ($goal): array {
            if ($state->unlocks->isClosed()) {
                return [$state, []];
            }

            return [new GoalState($state->value, $state->unlocks->closed($now)), [new GoalClosed($goal->id(), $now)]];
        });
    }

    /**
     * @param Closure(GoalState): int $value the new counter value, from the saved state
     */
    private function count(GoalDefinition $goal, Closure $value): Progress
    {
        if ($goal->countsDays()) {
            throw CounterRefused::countsDays($goal->id());
        }

        return $this->change($goal, function (GoalState $state, DateTimeImmutable $now) use ($goal, $value): array {
            $counted = $value($state);

            if ($counted < 0 || $counted > self::MAX_VALUE) {
                throw CounterRefused::outOfBounds($goal->id(), $counted, self::MAX_VALUE);
            }

            return $this->advance($goal, $counted, $state, $now);
        });
    }

    /**
     * @return array{GoalState, list<object>}
     */
    private function advance(GoalDefinition $goal, int $value, GoalState $state, DateTimeImmutable $now): array
    {
        return self::advanced($value, $goal->goal->advance($value, $state->unlocks, $now));
    }

    /**
     * @return array{GoalState, list<object>}
     */
    private static function advanced(int $value, Advance $advance): array
    {
        return [new GoalState($value, $advance->unlocks), $advance->events];
    }

    /**
     * Runs a decision under the goal's lock, saves what it gives, then sends its events.
     *
     * @param Closure(GoalState, DateTimeImmutable): array{GoalState, list<object>} $decide the state to save, and the
     *                                                                                      events to send once it is saved
     */
    private function change(GoalDefinition $goal, Closure $decide): Progress
    {
        $now = $this->clock->now();
        $events = [];

        $state = $this->states->exclusively($goal->id(), static function (GoalState $state) use ($decide, $now, &$events): GoalState {
            [$changed, $events] = $decide($state, $now);

            return $changed;
        });

        foreach ($events as $event) {
            $this->events?->dispatch($event);
        }

        return $goal->goal->progress($this->valueOf($goal, $state, $now), $state->unlocks);
    }

    /**
     * The counter value of the goal: the state's, or today's day for a goal that counts days.
     */
    private function valueOf(GoalDefinition $goal, GoalState $state, DateTimeImmutable $now): int
    {
        return $goal->start instanceof DateTimeImmutable ? Counter::dayOf($goal->start, $now) : $state->value;
    }
}
