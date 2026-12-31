<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\TransactionIsolationLevel;
use LogicException;
use Override;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\ReturnedPiece;
use Phil\EquipmentRental\Settlement;
use Phil\Reservation\Interval;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTransactions;
use Throwable;
use UnexpectedValueException;

/**
 * The rentals in four tables of the stockroom's connection, and the lock that keeps the last piece from leaving twice:
 * the equipments, their items, then the same items in the stockroom, each in the order of its identifiers.
 *
 * A line keeps the time its rental counts for, so that `occupying()` reads one index: from the earlier of its start and
 * its handover to the later of its end and its closing; always while it is out; never once cancelled or expired.
 */
final readonly class DbalRentals implements Rentals
{
    private Writer $writer;

    private RentalReader $reader;

    /**
     * @param DateTimeZone $timezone that of the counter, in which the spans are given
     */
    public function __construct(
        private Connection $connection,
        private RentalTables $tables,
        private StockroomTransactions $stock,
        DateTimeZone $timezone,
    ) {
        $this->writer = new Writer($connection);
        $this->reader = new RentalReader($connection, $tables, $timezone);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when the row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function get(string $id): ?Rental
    {
        // MySQL and MariaDB read a value with a space at its end as the one without.
        return array_find($this->reader->where('id = ?', [$id]), static fn (Rental $rental): bool => $id === $rental->id);
    }

    /**
     * The pieces handed over and returned are only added to: those kept already are not written again.
     *
     * @throws Exception when the database fails; nothing is then kept
     */
    #[Override]
    public function save(Rental $rental): void
    {
        $this->connection->transactional(function () use ($rental): void {
            $new = false === $this->connection->fetchOne(\sprintf('SELECT 1 FROM %s WHERE id = ?', $this->tables->rentals), [$rental->id]);
            $this->writer->put($this->tables->rentals, $rental->id, $this->values($rental) + ($new ? ['forget_holder' => 0] : []));
            $this->saveLines($rental);
            $this->writer->add($this->tables->handed, $this->added($this->tables->handed, $rental, $rental->handed));
            $this->writer->add($this->tables->returned, $this->added($this->tables->returned, $rental, $rental->returned));
        });
    }

    /**
     * @throws Exception when the database fails; nothing is then removed
     */
    #[Override]
    public function remove(string $id): void
    {
        $this->connection->transactional(function () use ($id): void {
            foreach ([$this->tables->returned, $this->tables->handed, $this->tables->lines] as $table) {
                $this->connection->delete($table, ['rental' => $id]);
            }

            $this->connection->delete($this->tables->rentals, ['id' => $id]);
        });
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function occupying(string $equipment, Interval $span): array
    {
        return $this->reader->where(
            \sprintf('id IN (SELECT rental FROM %s WHERE equipment = ? AND occupies_until > ? AND occupies_from < ?)', $this->tables->lines),
            [$equipment, $span->from, $span->until],
        );
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function ofReference(string $reference): array
    {
        return array_values(array_filter(
            $this->reader->where('reference = ?', [$reference], ['created_at', 'id']),
            static fn (Rental $rental): bool => $reference === $rental->reference,
        ));
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function starting(Interval $span, int $limit): array
    {
        return $this->reader->where('status = ? AND starts_at >= ? AND starts_at < ?', [RentalStatus::Confirmed->value, $span->from, $span->until], ['starts_at', 'id'], $limit);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function overdue(DateTimeImmutable $now, int $limit): array
    {
        return $this->reader->where('status = ? AND ends_at < ?', [RentalStatus::Out->value, $now->getTimestamp()], ['ends_at', 'id'], $limit);
    }

    /**
     * A hold is over from the second it expires in, as `Rental::isLive()` counts it.
     *
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function expiredHolds(DateTimeImmutable $now, int $limit): array
    {
        return $this->reader->where(
            'status = ? AND (hold_expires_at IS NULL OR hold_expires_at < ?)',
            [RentalStatus::Held->value, Row::microseconds($now->setTimestamp($now->getTimestamp() + 1)->setMicrosecond(0))],
            ['hold_expires_at', 'id'],
            $limit,
        );
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function settledBefore(DateTimeImmutable $before, int $limit): array
    {
        return $this->reader->where('is_settled = 1 AND closed_at < ?', [Row::microseconds($before)], ['closed_at', 'id'], $limit);
    }

    /**
     * Nothing is tried again after a deadlock: the work may have counted what it changed. Doctrine's
     * `RetryableException` goes up to the caller, who starts the whole request again.
     *
     * @throws LogicException when the caller has a transaction open that may not see what was committed since
     * @throws Exception      when the database fails; nothing of the work is then kept
     * @throws Throwable      what the work throws; nothing of it is then kept
     */
    #[Override]
    public function exclusively(array $equipments, Closure $work): mixed
    {
        $this->assertSeesCommits();
        $outermost = !$this->connection->isTransactionActive();

        try {
            return $this->locked($equipments, $work);
        } catch (Throwable $throwable) {
            $retryable = $this->retryable($throwable);

            if ($outermost && $retryable instanceof Throwable) {
                // A connection opens again at its next statement, with no transaction counted.
                $this->connection->close();
            }

            throw $retryable ?? $throwable;
        }
    }

    /**
     * MySQL undoes the whole transaction on a deadlock, its savepoints included: Doctrine then fails to go back to one,
     * hides the deadlock behind that second error, and still counts a transaction open.
     */
    private function retryable(?Throwable $throwable): ?Throwable
    {
        while ($throwable instanceof Throwable && !$throwable instanceof RetryableException) {
            $throwable = $throwable->getPrevious();
        }

        return $throwable;
    }

    /**
     * @template T
     *
     * @param non-empty-list<string> $equipments
     * @param Closure(): T           $work
     *
     * @return T
     *
     * @throws Exception when the database fails
     * @throws Throwable what the work throws
     */
    private function locked(array $equipments, Closure $work): mixed
    {
        return $this->connection->transactional(function () use ($equipments, $work): mixed {
            // Under repeatable reads, the first plain read freezes what the transaction sees: every read before the last
            // lock is a locking one.
            $this->lock('id', $this->tables->equipment, 'id', $equipments);

            // The rows stay locked until the transaction around ends, not each of these calls.
            foreach (array_chunk($this->lock('item', $this->tables->items, 'equipment', $equipments), StockroomTransactions::MAX_ITEMS) as $items) {
                $this->stock->run(static fn (): null => null, ...$items);
            }

            return $work();
        });
    }

    /**
     * @param non-empty-list<string> $equipments
     *
     * @return list<string> the values of the column, sorted
     */
    private function lock(string $column, string $table, string $key, array $equipments): array
    {
        $values = $this->connection->fetchFirstColumn(
            \sprintf('SELECT %s FROM %s WHERE %s IN (?) ORDER BY %s%s', $column, $table, $key, $column, $this->connection->getDatabasePlatform() instanceof SQLitePlatform ? '' : ' FOR UPDATE'),
            [$equipments],
            [ArrayParameterType::STRING],
        );

        return array_map(static fn (mixed $value): string => \is_string($value) ? $value : throw new UnexpectedValueException('An identifier of the rentals is not a text.'), $values);
    }

    /**
     * @throws LogicException when a transaction is open under repeatable reads: it may have been reading since before the
     *                        last piece left
     */
    private function assertSeesCommits(): void
    {
        if ($this->connection->isTransactionActive()
            && !$this->connection->getDatabasePlatform() instanceof SQLitePlatform
            && TransactionIsolationLevel::READ_COMMITTED !== $this->connection->getTransactionIsolation()) {
            throw new LogicException('A rental is changed outside any transaction, or in one whose isolation level is "read committed": an older view of the stock would rent the same piece twice.');
        }
    }

    /**
     * The lines are written again only when they changed; else only the time they count for is.
     */
    private function saveLines(Rental $rental): void
    {
        [$from, $until] = $this->occupied($rental);
        $kept = $this->connection->fetchAllAssociative(
            \sprintf('SELECT equipment, quantity, deposit, late_amount, late_every, late_grace, late_maximum FROM %s WHERE rental = ? ORDER BY position', $this->tables->lines),
            [$rental->id],
        );
        $lines = array_map(static fn (RentedLine $line): array => [
            'equipment' => $line->equipment,
            'quantity' => $line->quantity,
            'deposit' => $line->deposit?->minorUnits,
            'late_amount' => $line->lateFee?->amount->minorUnits,
            'late_every' => $line->lateFee?->everyMinutes,
            'late_grace' => $line->lateFee?->graceMinutes,
            'late_maximum' => $line->lateFee?->maximum?->minorUnits,
        ], $rental->lines);

        if ($lines === array_map($this->line(...), $kept)) {
            $this->connection->update($this->tables->lines, ['occupies_from' => $from, 'occupies_until' => $until], ['rental' => $rental->id]);

            return;
        }

        $this->connection->delete($this->tables->lines, ['rental' => $rental->id]);
        $this->writer->add($this->tables->lines, array_map(
            static fn (array $line, int $position): array => ['rental' => $rental->id, 'position' => $position] + $line + ['occupies_from' => $from, 'occupies_until' => $until],
            $lines,
            array_keys($lines),
        ));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return non-empty-array<string, int|string|null>
     */
    private function line(array $row): array
    {
        $row = new Row($row);

        return [
            'equipment' => $row->string('equipment'),
            'quantity' => $row->integer('quantity'),
            'deposit' => $row->number('deposit'),
            'late_amount' => $row->number('late_amount'),
            'late_every' => $row->number('late_every'),
            'late_grace' => $row->number('late_grace'),
            'late_maximum' => $row->number('late_maximum'),
        ];
    }

    /**
     * The rows of the pieces the table does not hold yet.
     *
     * @param list<HandedPiece>|list<ReturnedPiece> $pieces
     *
     * @return list<non-empty-array<string, int|string|null>>
     */
    private function added(string $table, Rental $rental, array $pieces): array
    {
        if ([] === $pieces) {
            return [];
        }

        $kept = \count($this->connection->fetchFirstColumn(\sprintf('SELECT position FROM %s WHERE rental = ?', $table), [$rental->id]));
        $rows = [];

        foreach (\array_slice($pieces, $kept, preserve_keys: true) as $position => $piece) {
            $rows[] = [
                'rental' => $rental->id,
                'position' => $position,
                'equipment' => $piece->equipment,
                'item' => $piece->item,
                'quantity' => $piece->quantity,
                'note' => $piece->evidence->note,
                'photos' => $this->photos($piece->evidence),
            ] + ($piece instanceof ReturnedPiece ? ['item_condition' => $piece->condition->value, 'returned_at' => Row::microseconds($piece->at)] : []);
        }

        return $rows;
    }

    private function photos(Evidence $evidence): string
    {
        return json_encode($evidence->photos, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return non-empty-array<string, int|string|null>
     */
    private function values(Rental $rental): array
    {
        $settlement = $rental->settlement;
        $currency = $settlement?->deposit->currency;

        foreach ($rental->lines as $line) {
            $currency ??= $line->deposit->currency ?? $line->lateFee?->amount->currency;
        }

        $moment = static fn (?DateTimeImmutable $moment): ?int => $moment instanceof DateTimeImmutable ? Row::microseconds($moment) : null;

        return [
            'holder' => $rental->holder,
            'starts_at' => $rental->interval->from,
            'ends_at' => $rental->interval->until,
            'status' => $rental->status->value,
            'created_at' => $moment($rental->createdAt),
            'hold_expires_at' => $moment($rental->holdExpiresAt),
            'reference' => $rental->reference,
            'deposit_reference' => $rental->depositReference,
            'handed_over_at' => $moment($rental->handedOverAt),
            'closed_at' => $moment($rental->closedAt),
            'currency' => $currency?->code,
            'settled_deposit' => $settlement?->deposit->minorUnits,
            'settled_late_fee' => $settlement?->lateFee->minorUnits,
            'settled_damages' => $settlement?->damages->minorUnits,
            'settled_collected' => $settlement instanceof Settlement ? (int) $settlement->collected : null,
            'is_settled' => (int) $rental->isSettled(),
        ];
    }

    /**
     * @return array{?int, ?int} the time the rental counts for, in seconds; null when it does not count
     */
    private function occupied(Rental $rental): array
    {
        $from = $rental->interval->from;
        $until = $rental->interval->until;

        return match ($rental->status) {
            RentalStatus::Out => [0, \PHP_INT_MAX],
            RentalStatus::Cancelled, RentalStatus::Expired => [null, null],
            default => [
                min($from, $rental->handedOverAt?->getTimestamp() ?? $from),
                max($until, $rental->closedAt?->getTimestamp() ?? $until),
            ],
        };
    }
}
