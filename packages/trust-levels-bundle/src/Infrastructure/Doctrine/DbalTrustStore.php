<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\TrustLevels\Contract\TrustStoreInterface;
use Phil\TrustLevels\Pin;
use Phil\TrustLevels\PinKind;
use Phil\TrustLevels\TrustState;
use Phil\TrustLevelsBundle\Application\Exception\StoredTrustUnreadable;

/**
 * Where each member stands, one row per member in {@see TrustTables::members()}, on any platform Doctrine DBAL
 * supports.
 *
 * A save is an `UPDATE`; when no row exists yet, an `INSERT`, and when a concurrent request inserted it first — the
 * primary key refuses the second —, the `UPDATE` again. The `INSERT` runs in a transaction of its own, a savepoint
 * when the application's is open, so that the refusal does not abort the application's transaction on PostgreSQL. The role of the application needs `SELECT`, `INSERT` and
 * `UPDATE` on the table, and `DELETE` for the erasure of phil/privacy-bundle.
 */
final readonly class DbalTrustStore implements TrustStoreInterface
{
    /**
     * Who set a pin, once the member who set it is erased: no member identifier holds square brackets in practice, and
     * the pin still reads.
     */
    public const string ERASED = '[erased]';

    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = TrustTables::DEFAULT_PREFIX,
    ) {
        $this->table = TrustTables::members($prefix);
    }

    #[Override]
    public function find(string $member): ?TrustState
    {
        $row = $this->connection->fetchAssociative(
            'SELECT level, since, failing_since, pin_kind, pin_level, pin_by, pin_reason, pin_at FROM '.$this->table.' WHERE member = ?',
            [$member],
        );

        if (false === $row) {
            return null;
        }

        return new TrustState(
            $member,
            $this->text($row, 'level'),
            TrustTables::read($row['since'], $this->table, 'since'),
            null === $row['failing_since'] ? null : TrustTables::read($row['failing_since'], $this->table, 'failing_since'),
            null === $row['pin_kind'] ? null : $this->pin($row),
        );
    }

    #[Override]
    public function save(TrustState $state): void
    {
        $pin = $state->pin;
        $values = [
            'level' => $state->level,
            'since' => TrustTables::write($state->since),
            'failing_since' => $state->failingSince instanceof DateTimeImmutable ? TrustTables::write($state->failingSince) : null,
            'pin_kind' => $pin?->kind->value,
            'pin_level' => $pin?->level,
            'pin_by' => $pin?->by,
            'pin_reason' => $pin?->reason,
            'pin_at' => $pin instanceof Pin ? TrustTables::write($pin->at) : null,
        ];

        if ($this->connection->update($this->table, $values, ['member' => $state->member]) > 0) {
            return;
        }

        try {
            // A savepoint inside the application's transaction, which PostgreSQL would abort on the refused INSERT.
            $this->connection->transactional(fn (Connection $connection): int|string => $connection->insert($this->table, ['member' => $state->member] + $values));
        } catch (UniqueConstraintViolationException) {
            // A concurrent save inserted the row first, or the row already held these very values.
            $this->connection->update($this->table, $values, ['member' => $state->member]);
        }
    }

    /**
     * The pins the member set on other members, oldest first, without naming them.
     *
     * @return list<Pin>
     */
    public function pinsSetBy(string $member): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT pin_kind, pin_level, pin_by, pin_reason, pin_at FROM '.$this->table.' WHERE pin_by = ? ORDER BY pin_at, member',
            [$member],
        );

        return array_map($this->pin(...), $rows);
    }

    /**
     * Forgets the member: their row goes, and the pins they set on others name {@see self::ERASED} instead. Running it
     * again changes nothing more.
     */
    public function forget(string $member): void
    {
        $this->connection->transactional(function (Connection $connection) use ($member): void {
            $connection->delete($this->table, ['member' => $member]);
            $connection->update($this->table, ['pin_by' => self::ERASED], ['pin_by' => $member]);
        });
    }

    /**
     * @param array<string, mixed> $row
     */
    private function pin(array $row): Pin
    {
        $kind = PinKind::tryFrom($this->text($row, 'pin_kind'));

        if (!$kind instanceof PinKind) {
            throw StoredTrustUnreadable::column($this->table, 'pin_kind');
        }

        return new Pin(
            $kind,
            $this->text($row, 'pin_level'),
            $this->text($row, 'pin_by'),
            $this->text($row, 'pin_reason'),
            TrustTables::read($row['pin_at'], $this->table, 'pin_at'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        if (!\is_string($value)) {
            throw StoredTrustUnreadable::column($this->table, $column);
        }

        return $value;
    }
}
