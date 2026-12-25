<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Move;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\TransactionIsolationLevel;
use Doctrine\ORM\EntityManagerInterface;
use Phil\TenancyBundle\Application\Contract\TenantPlacement;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Application\Contract\PlacementStore;
use Phil\TenancyDatabaseBundle\Application\Contract\TenantDatabaseAvailability;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotCopyable;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotMoved;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotPurged;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\PinnedConnection;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\TenantDatabaseRouter;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockInterface;
use Throwable;

/**
 * Moves a tenant from one database to another — from the shared database to one of its own, back, or between two
 * dedicated ones — and changes its placement only once its rows are copied and verified.
 *
 * 1. The move takes the lock of the tenant ({@see MoveLocks}), then reads its placement: two moves of one tenant never
 *    run at once.
 * 2. It is refused when tables outside the {@see CopyPlan} reference the rows it would delete.
 * 3. The tenant is suspended: its requests are answered with a `503` and its messages wait. The move waits for the
 *    requests already started to finish.
 * 4. Its rows are copied to the target in one transaction, table by table in the order of the plan, after any rows of
 *    the tenant left in the target are deleted; on PostgreSQL, each generated key's sequence catches up.
 * 5. In a transaction of the source that locks the rows as it reads them, each table is compared, row by row in the
 *    order of its key, with the target. The placement is recorded in the {@see PlacementStore}, then the source is
 *    emptied of the tenant's rows, unless they are kept, and the transaction ends: a write that comes in between waits,
 *    or makes the comparison fail.
 * 6. The rows of the tenant still in the source are counted: those of a write that was waiting.
 * 7. The tenant is resumed.
 *
 * Any failure before the placement is recorded, and a stop asked for before then, rolls the move back: the copied rows
 * are deleted from the target, and the tenant is served from its source, unchanged.
 *
 * The source and the target are two connections of their own, opened with the parameters of the managed connection
 * pinned to each database, and closed at the end. The move runs in the tenant, so that row-level security, if it is
 * enabled, lets its rows through.
 */
final readonly class TenantMover
{
    /**
     * The rows copied or compared between two looks at the stop.
     */
    private const int ROWS_BETWEEN_STOPS = 500;

    private const int POLL_MICROSECONDS = 100_000;

    private const int NANOSECONDS = 1_000_000_000;

    /**
     * @param int $drain the seconds given to the requests already started when the tenant is suspended
     */
    public function __construct(
        private Connection $connection,
        private TenantDatabaseRouter $router,
        private EntityManagerInterface $entityManager,
        private TenantPlacement $placement,
        private TenantDatabaseAvailability $availability,
        private TenantContext $context,
        private MoveLocks $locks,
        private int $drain,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * A tenant already in the target is resumed, if a move that was interrupted left it suspended.
     *
     * @throws TenantNotMoved    when the move failed and was rolled back, or the placement cannot change
     * @throws TenantNotCopyable when the mapping cannot be copied table by table, or tables outside it would lose rows
     */
    public function move(TenantId $tenant, Placement $target, bool $keepSource = false, MoveStop $stop = new MoveStop()): MoveReport
    {
        $store = $this->store($tenant);

        return $this->locked($tenant, function (LockInterface $lock) use ($store, $tenant, $target, $keepSource, $stop): MoveReport {
            $source = $store->placementOf($tenant);

            if ($source->equals($target)) {
                $suspended = $this->availability->isTenantSuspended($tenant);

                if ($suspended) {
                    $this->availability->resumeTenant($tenant);
                }

                return new MoveReport($tenant, $source, $target, [], false, resumed: $suspended);
            }

            $plan = CopyPlan::of($this->entityManager);

            return $this->context->within($tenant, fn (): MoveReport => $this->between($source, $target, function (Connection $from, Connection $to) use ($store, $lock, $tenant, $source, $target, $plan, $keepSource, $stop): MoveReport {
                $this->refuseUnreached($from, $to, $plan, $tenant, $keepSource);
                $this->availability->suspendTenant($tenant);

                try {
                    $this->drain($stop);

                    return $this->moveSuspended($store, $lock, $from, $to, $tenant, $source, $target, $plan, $keepSource, $stop);
                } finally {
                    $this->availability->resumeTenant($tenant);
                }
            }));
        });
    }

    /**
     * Deletes the rows a tenant left in a former database: those of a move that kept its source, or that was
     * interrupted as it emptied it.
     *
     * The tenant has lived in its current database since, so the two cannot be equal. The rows of the former one whose
     * key the current one does not have are counted: deleted since, or never copied. `$confirm` decides on them.
     *
     * @param callable(array<string, int>): bool $confirm receives these rows, by table; not called when there are none
     *
     * @return array<string, int> the rows deleted, by table
     *
     * @throws TenantNotMoved    when the tenant is being moved, or the placement cannot change
     * @throws TenantNotPurged   when the tenant does not live in the current database, lives in the former one, or the
     *                           rows missing are not confirmed
     * @throws TenantNotCopyable when tables outside the tenant would lose rows
     */
    public function purge(TenantId $tenant, Placement $current, Placement $former, callable $confirm): array
    {
        $store = $this->store($tenant);

        return $this->locked($tenant, fn (): array => $this->purgeLocked($store, $tenant, $current, $former, $confirm));
    }

    /**
     * @param callable(array<string, int>): bool $confirm
     *
     * @return array<string, int>
     */
    private function purgeLocked(PlacementStore $store, TenantId $tenant, Placement $current, Placement $former, callable $confirm): array
    {
        $placement = $store->placementOf($tenant);

        if (!$placement->equals($current)) {
            throw TenantNotPurged::livesElsewhere($tenant, $placement, $current);
        }

        if ($current->equals($former)) {
            throw TenantNotPurged::livesThere($tenant, $current);
        }

        return $this->context->within($tenant, fn (): mixed => $this->between($former, $current, fn (Connection $from, Connection $to): array => $this->purgeRows($from, $to, $tenant, $current, $former, $confirm)));
    }

    /**
     * @param callable(array<string, int>): bool $confirm
     *
     * @return array<string, int>
     */
    private function purgeRows(Connection $from, Connection $to, TenantId $tenant, Placement $current, Placement $former, callable $confirm): array
    {
        $plan = CopyPlan::of($this->entityManager);
        $rows = $this->rows($from, $plan, $tenant);
        $unreached = CopyPlan::unreached($this->entityManager, $plan, $from);

        if ([] !== $rows && [] !== $unreached) {
            throw TenantNotCopyable::unreachedWhereRowsAreReplaced($unreached);
        }

        $missing = $this->missing($from, $to, $plan, $tenant);

        if ([] !== $missing && !$confirm($missing)) {
            throw TenantNotPurged::missing($tenant, $former, $current, $missing);
        }

        $from->transactional(fn () => $this->delete($from, $plan, $tenant));

        return $rows;
    }

    private function store(TenantId $tenant): PlacementStore
    {
        return $this->placement instanceof PlacementStore ? $this->placement : throw TenantNotMoved::placementIsReadOnly($tenant);
    }

    /**
     * @template T
     *
     * @param callable(LockInterface): T $work
     *
     * @return T
     */
    private function locked(TenantId $tenant, callable $work): mixed
    {
        $lock = $this->locks->of($tenant);

        if (!$lock->acquire()) {
            throw TenantNotMoved::alreadyMoving($tenant);
        }

        try {
            return $work($lock);
        } finally {
            try {
                $lock->release();
            } catch (Throwable $failure) {
                // Its connection is gone, and the lock with it: the outcome of the move stands.
                $this->logger?->warning('The lock of the move of the tenant "{tenant}" could not be released: {failure}.', ['tenant' => $tenant->value, 'failure' => $failure::class]);
            }
        }
    }

    /**
     * @template T
     *
     * @param callable(Connection, Connection): T $work
     *
     * @return T
     */
    private function between(Placement $source, Placement $target, callable $work): mixed
    {
        $from = $this->open($source);
        $to = $this->open($target);

        try {
            return $work($from, $to);
        } finally {
            $from->close();
            $to->close();
        }
    }

    /**
     * The source loses its rows unless they are kept; the target always loses those the tenant left there, before the
     * copy.
     *
     * @param list<CopyTable> $plan
     */
    private function refuseUnreached(Connection $from, Connection $to, array $plan, TenantId $tenant, bool $keepSource): void
    {
        $unreached = $keepSource ? [] : CopyPlan::unreached($this->entityManager, $plan, $from);

        if ([] !== $unreached) {
            throw TenantNotCopyable::unreached($unreached);
        }

        $unreached = CopyPlan::unreached($this->entityManager, $plan, $to);

        if ([] !== $unreached && [] !== $this->rows($to, $plan, $tenant)) {
            throw TenantNotCopyable::unreachedWhereRowsAreReplaced($unreached);
        }
    }

    private function drain(MoveStop $stop): void
    {
        $end = hrtime(true) + $this->drain * self::NANOSECONDS;

        while (null === $stop->signal() && hrtime(true) < $end) {
            usleep(self::POLL_MICROSECONDS);
        }
    }

    /**
     * @param list<CopyTable> $plan
     */
    private function moveSuspended(PlacementStore $store, LockInterface $lock, Connection $from, Connection $to, TenantId $tenant, Placement $source, Placement $target, array $plan, bool $keepSource, MoveStop $stop): MoveReport
    {
        $placing = false;

        try {
            $rows = $this->copyAll($from, $to, $tenant, $target, $plan, $stop);
            $from->setTransactionIsolation(TransactionIsolationLevel::REPEATABLE_READ);
            $from->beginTransaction();
            $this->verify($from, $to, $tenant, $target, $plan, $stop);

            if (!$this->holds($lock)) {
                throw TenantNotMoved::lockLost($tenant, $target);
            }

            if (!$store->placementOf($tenant)->equals($source)) {
                throw TenantNotMoved::placementChanged($tenant, $target);
            }

            $this->continueUnlessStopped($stop, $tenant, $target);
            $placing = true;
            // The last step that can fail: once it returns, the tenant lives in the target.
            $store->place($tenant, $target);
        } catch (Throwable $throwable) {
            $this->rollBack($store, $lock, $from, $to, $tenant, $source, $target, $plan, $placing);

            throw $throwable instanceof TenantNotMoved ? $throwable : TenantNotMoved::because($tenant, $target, $throwable);
        }

        $purged = $this->finish($from, $tenant, $source, $target, $plan, $keepSource);
        $this->logger?->info('The tenant "{tenant}" moved from "{from}" to "{to}".', ['tenant' => $tenant->value, 'from' => $source->toString(), 'to' => $target->toString()]);

        return new MoveReport($tenant, $source, $target, $rows, $purged, $purged ? $this->leftovers($from, $tenant, $source, $plan) : []);
    }

    /**
     * @param list<CopyTable> $plan
     *
     * @return array<string, int>
     */
    private function copyAll(Connection $from, Connection $to, TenantId $tenant, Placement $target, array $plan, MoveStop $stop): array
    {
        return $to->transactional(function () use ($from, $to, $tenant, $target, $plan, $stop): array {
            $this->delete($to, $plan, $tenant);
            $rows = [];

            foreach ($plan as $table) {
                $rows[$table->table] = $this->copy($from, $to, $table, $tenant, $target, $stop);
            }

            $this->catchUpSequences($to, $plan);

            return $rows;
        });
    }

    /**
     * Compares each table, and leaves the rows of the source locked until its transaction ends.
     *
     * @param list<CopyTable> $plan
     */
    private function verify(Connection $from, Connection $to, TenantId $tenant, Placement $target, array $plan, MoveStop $stop): void
    {
        foreach ($plan as $table) {
            if (!hash_equals($this->digest($from, $table->selectForUpdate(), $tenant, $target, $stop), $this->digest($to, $table->select(), $tenant, $target, $stop))) {
                throw TenantNotMoved::verificationFailed($tenant, $target, $table->table);
            }
        }
    }

    /**
     * Empties the source and ends its transaction. The tenant is served from its target already: a failure here leaves
     * rows that are only unused.
     *
     * @param list<CopyTable> $plan
     *
     * @return bool whether the source was emptied
     */
    private function finish(Connection $from, TenantId $tenant, Placement $source, Placement $target, array $plan, bool $keepSource): bool
    {
        try {
            if (!$keepSource) {
                $this->delete($from, $plan, $tenant);
            }

            $from->commit();

            return !$keepSource;
        } catch (Throwable $throwable) {
            $this->logger?->warning('The tenant "{tenant}" moved to "{to}", but its rows were left in "{from}": {failure}.', ['tenant' => $tenant->value, 'from' => $source->toString(), 'to' => $target->toString(), 'failure' => $throwable::class]);

            return false;
        }
    }

    /**
     * @param list<CopyTable> $plan
     *
     * @return array<string, int>
     */
    private function leftovers(Connection $from, TenantId $tenant, Placement $source, array $plan): array
    {
        try {
            $leftovers = $this->rows($from, $plan, $tenant);
        } catch (Throwable $throwable) {
            $this->logger?->warning('The rows of the tenant "{tenant}" left in "{from}" could not be counted: {failure}.', ['tenant' => $tenant->value, 'from' => $source->toString(), 'failure' => $throwable::class]);

            return [];
        }

        if ([] !== $leftovers) {
            $this->logger?->warning('Rows of the tenant "{tenant}" were written to "{from}" as it was emptied.', ['tenant' => $tenant->value, 'from' => $source->toString(), 'rows' => $leftovers]);
        }

        return $leftovers;
    }

    /**
     * @param list<CopyTable> $plan
     * @param bool            $placing whether the target may have been recorded as the placement
     */
    private function rollBack(PlacementStore $store, LockInterface $lock, Connection $from, Connection $to, TenantId $tenant, Placement $source, Placement $target, array $plan, bool $placing): void
    {
        try {
            if ($from->isTransactionActive()) {
                $from->rollBack();
            }

            // Without the lock, or with a placement this move did not give, another move may be under way: what is in the
            // target may be its own.
            $placement = $store->placementOf($tenant);

            if (!$this->holds($lock) || (!$placement->equals($source) && (!$placing || !$placement->equals($target)))) {
                $this->logger?->error('The move of the tenant "{tenant}" to "{to}" stopped without its lock, or its placement changed: the rows copied were left there.', ['tenant' => $tenant->value, 'to' => $target->toString()]);

                return;
            }

            if ($placing) {
                // A store that failed half-way may hold the target: the source is recorded again before anything else.
                $store->place($tenant, $source);
            }

            $to->transactional(fn () => $this->delete($to, $plan, $tenant));
        } catch (Throwable $throwable) {
            $this->logger?->error('The move of the tenant "{tenant}" to "{to}" could not be rolled back entirely: {failure}.', ['tenant' => $tenant->value, 'to' => $target->toString(), 'failure' => $throwable::class]);
        }
    }

    private function holds(LockInterface $lock): bool
    {
        try {
            return $lock->isAcquired();
        } catch (Throwable) {
            return false;
        }
    }

    private function continueUnlessStopped(MoveStop $stop, TenantId $tenant, Placement $target): void
    {
        $signal = $stop->signal();

        if (null !== $signal) {
            throw TenantNotMoved::stopped($tenant, $target, $signal);
        }
    }

    /**
     * The rows of the tenant in a database, by table; a table without any is left out.
     *
     * @param list<CopyTable> $plan
     *
     * @return array<string, int>
     */
    private function rows(Connection $connection, array $plan, TenantId $tenant): array
    {
        $rows = [];

        foreach ($plan as $table) {
            $count = $connection->fetchOne($table->count(), [$tenant->value]);

            if (is_numeric($count) && (int) $count > 0) {
                $rows[$table->table] = (int) $count;
            }
        }

        return $rows;
    }

    /**
     * The rows of a database whose key another one does not have, by table.
     *
     * @param list<CopyTable> $plan
     *
     * @return array<string, int>
     */
    private function missing(Connection $from, Connection $in, array $plan, TenantId $tenant): array
    {
        $missing = [];

        foreach ($plan as $table) {
            $keys = array_fill_keys(array_map($this->key(...), $in->fetchAllNumeric($table->selectKeys(), [$tenant->value])), true);
            $rows = 0;

            foreach ($from->iterateNumeric($table->selectKeys(), [$tenant->value]) as $key) {
                $rows += isset($keys[$this->key($key)]) ? 0 : 1;
            }

            if ($rows > 0) {
                $missing[$table->table] = $rows;
            }
        }

        return $missing;
    }

    /**
     * @param list<mixed> $values
     */
    private function key(array $values): string
    {
        return implode('', array_map(fn (mixed $value): string => $this->canonical('', $this->value($value)), $values));
    }

    private function copy(Connection $from, Connection $to, CopyTable $table, TenantId $tenant, Placement $target, MoveStop $stop): int
    {
        $this->continueUnlessStopped($stop, $tenant, $target);
        $copied = 0;
        $insert = null;

        foreach ($from->iterateAssociative($table->select(), [$tenant->value]) as $row) {
            $insert ??= \sprintf(
                'INSERT INTO %s (%s) VALUES (%s)',
                $table->table,
                implode(', ', array_map($to->quoteSingleIdentifier(...), array_keys($row))),
                implode(', ', array_fill(0, \count($row), '?')),
            );
            $values = array_values($row);
            $to->executeStatement($insert, array_map($this->value(...), $values), array_map($this->type(...), $values));

            if (0 === ++$copied % self::ROWS_BETWEEN_STOPS) {
                $this->continueUnlessStopped($stop, $tenant, $target);
            }
        }

        return $copied;
    }

    /**
     * @param list<CopyTable> $plan
     */
    private function delete(Connection $connection, array $plan, TenantId $tenant): void
    {
        foreach (array_reverse($plan) as $table) {
            $connection->executeStatement($table->delete(), [$tenant->value]);
        }
    }

    /**
     * The rows of the tenant in a table, hashed in the order of its key.
     */
    private function digest(Connection $connection, string $select, TenantId $tenant, Placement $target, MoveStop $stop): string
    {
        $this->continueUnlessStopped($stop, $tenant, $target);
        $hash = hash_init('sha256');
        $read = 0;

        foreach ($connection->iterateAssociative($select, [$tenant->value]) as $row) {
            if (0 === ++$read % self::ROWS_BETWEEN_STOPS) {
                $this->continueUnlessStopped($stop, $tenant, $target);
            }

            foreach ($row as $column => $value) {
                hash_update($hash, $this->canonical($column, $this->value($value)));
            }

            hash_update($hash, "\n");
        }

        return hash_final($hash);
    }

    /**
     * On PostgreSQL, a generated key draws on a sequence that the copied rows did not advance: it moves up to the
     * largest key, so that the next row inserted in the target does not collide, and never back.
     *
     * @param list<CopyTable> $plan
     */
    private function catchUpSequences(Connection $connection, array $plan): void
    {
        if (!$connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return;
        }

        foreach ($plan as $table) {
            if (null === $table->keyTable || null === $table->key) {
                continue;
            }

            $sequence = $connection->fetchOne('SELECT pg_get_serial_sequence(?, ?)', [$table->keyTable, $table->key]);

            if (!\is_string($sequence)) {
                continue;
            }

            $largest = $connection->fetchOne(\sprintf('SELECT MAX(%s) FROM %s', $table->key, $table->table));

            if (is_numeric($largest)) {
                // Never backwards: a target that already holds other rows may have drawn further.
                $connection->executeQuery('SELECT setval(?::regclass, GREATEST(?, COALESCE(pg_sequence_last_value(?::regclass), 0)))', [$sequence, (int) $largest, $sequence], [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING]);
            }
        }
    }

    private function open(Placement $placement): Connection
    {
        return PinnedConnection::open($this->connection, $this->router, $placement);
    }

    /**
     * A value as it compares and binds: a stream — a binary column on PostgreSQL — read into a string.
     */
    private function value(mixed $value): mixed
    {
        return \is_resource($value) ? (string) stream_get_contents($value, offset: 0) : $value;
    }

    /**
     * A column and its value, each prefixed with its length, so that no two rows hash alike by shifting bytes from one
     * column to the next.
     */
    private function canonical(string $column, mixed $value): string
    {
        $text = match (true) {
            null === $value => 'N',
            \is_bool($value) => $value ? 'B1' : 'B0',
            \is_int($value) => 'I'.$value,
            \is_float($value) => 'F'.\sprintf('%.17g', $value),
            \is_string($value) => 'S'.$value,
            default => 'U'.get_debug_type($value),
        };

        return \strlen($column).':'.$column.\strlen($text).':'.$text;
    }

    private function type(mixed $value): ParameterType
    {
        return match (true) {
            null === $value => ParameterType::NULL,
            \is_int($value) => ParameterType::INTEGER,
            \is_bool($value) => ParameterType::BOOLEAN,
            \is_resource($value) => ParameterType::LARGE_OBJECT,
            default => ParameterType::STRING,
        };
    }
}
