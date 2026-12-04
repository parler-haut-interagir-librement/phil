<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Milestones\Unlocks;
use Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface;
use Phil\MilestonesBundle\Domain\Model\GoalRecord;
use Phil\MilestonesBundle\Domain\ValueObject\GoalState;
use Psr\Clock\ClockInterface;
use Throwable;
use UnexpectedValueException;

/**
 * The goals' rows, through the connection. `exclusively()` runs its work in a transaction that first updates the
 * goal's row: the database holds the other requests on the goal until it commits. A goal's first change inserts its
 * row; when another request inserted it first, the insert's savepoint rolls back and the update waits for that
 * request's lock. Writing through the connection never flushes the application's entities.
 */
final readonly class DoctrineGoalStateRepository implements GoalStateRepositoryInterface
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function state(string $goalId): GoalState
    {
        $row = $this->connection->fetchAssociative('SELECT counter_value, unlocks FROM '.GoalRecord::TABLE.' WHERE id = ?', [$goalId]);

        return false === $row ? GoalState::initial() : $this->hydrate($row);
    }

    #[Override]
    public function exclusively(string $goalId, Closure $work): GoalState
    {
        $this->connection->beginTransaction();

        try {
            if (0 === $this->claim($goalId)) {
                $this->insert($goalId);
                $this->claim($goalId);
            }

            $state = $this->state($goalId);
            $changed = $work($state);

            if (!$changed->equals($state)) {
                $this->connection->update(
                    GoalRecord::TABLE,
                    ['counter_value' => $changed->value, 'unlocks' => $changed->unlocks->toString(), 'updated_at' => $this->clock->now()],
                    ['id' => $goalId],
                    ['updated_at' => Types::DATETIME_UTC_IMMUTABLE],
                );
            }
        } catch (Throwable $throwable) {
            $this->connection->rollBack();

            throw $throwable;
        }

        $this->connection->commit();

        return $changed;
    }

    /**
     * Takes the goal's lock.
     *
     * @return int|string how many rows the lock took: 0 when the goal has no row yet
     */
    private function claim(string $goalId): int|string
    {
        return $this->connection->executeStatement('UPDATE '.GoalRecord::TABLE.' SET claims = claims + 1 WHERE id = ?', [$goalId]);
    }

    private function insert(string $goalId): void
    {
        $this->connection->beginTransaction();

        try {
            $this->connection->insert(
                GoalRecord::TABLE,
                ['id' => $goalId, 'counter_value' => 0, 'unlocks' => Unlocks::none()->toString(), 'claims' => 0, 'updated_at' => $this->clock->now()],
                ['updated_at' => Types::DATETIME_UTC_IMMUTABLE],
            );
        } catch (UniqueConstraintViolationException) {
            $this->connection->rollBack();

            return;
        }

        $this->connection->commit();
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws UnexpectedValueException when the row is not one the bundle wrote
     */
    private function hydrate(array $row): GoalState
    {
        $value = $row['counter_value'];
        $unlocks = $row['unlocks'];

        if (!is_numeric($value) || !\is_string($unlocks)) {
            throw new UnexpectedValueException(\sprintf('The row of a goal holds no counter value or no unlocks in the table "%s".', GoalRecord::TABLE));
        }

        return new GoalState((int) $value, Unlocks::fromString($unlocks));
    }
}
