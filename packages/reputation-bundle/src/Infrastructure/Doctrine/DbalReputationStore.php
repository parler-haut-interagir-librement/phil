<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\Reputation\Contract\ReputationStoreInterface;
use Phil\Reputation\Entry;
use Phil\Reputation\EntryType;
use Phil\ReputationBundle\Application\Contract\SerialVotesInterface;
use Phil\ReputationBundle\Application\Exception\StoredEntryUnreadable;
use Phil\ReputationBundle\Application\SerialVote;

/**
 * The ledger in Doctrine DBAL.
 *
 * An entry is looked for, then updated or inserted: on MySQL, an `UPDATE` that finds no row locks the gap around it, and
 * two new entries would deadlock. The `INSERT` runs in a transaction of its own, a savepoint inside another: when a
 * concurrent request inserted the row first, PostgreSQL would otherwise abort the whole transaction.
 */
final readonly class DbalReputationStore implements ReputationStoreInterface, SerialVotesInterface
{
    /** Who made a correction, once their account is erased. */
    public const string ERASED = '[erased]';

    private const string COLUMNS = 'entry_id, entry_type, member, points, capped, given_by, recorded_at, ledger_day, annulled, kind, subject, reason';

    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = ReputationTables::DEFAULT_PREFIX,
    ) {
        $this->table = ReputationTables::entries($prefix);
    }

    #[Override]
    public function find(string $id): ?Entry
    {
        return $this->entries('entry_id = ?', [$id])[0] ?? null;
    }

    #[Override]
    public function add(Entry $entry): void
    {
        $values = [
            'entry_type' => $entry->type->value,
            'member' => $entry->member,
            'points' => $entry->points,
            'capped' => $entry->capped ? 1 : 0,
            'given_by' => $entry->by,
            'recorded_at' => ReputationTables::write($entry->at),
            'ledger_day' => $entry->day,
            'annulled' => $entry->annulled ? 1 : 0,
            'kind' => $entry->kind,
            'subject' => $entry->subject,
            'reason' => $entry->reason,
        ];

        if (false !== $this->connection->fetchOne('SELECT 1 FROM '.$this->table.' WHERE entry_id = ?', [$entry->id])) {
            $this->connection->update($this->table, $values, ['entry_id' => $entry->id]);

            return;
        }

        try {
            $this->connection->transactional(fn (Connection $connection): int|string => $connection->insert($this->table, ['entry_id' => $entry->id] + $values));
        } catch (UniqueConstraintViolationException) {
            // A concurrent request came first.
            $this->connection->update($this->table, $values, ['entry_id' => $entry->id]);
        }
    }

    #[Override]
    public function remove(string $id): void
    {
        $this->connection->delete($this->table, ['entry_id' => $id]);
    }

    #[Override]
    public function entriesOf(string $member): array
    {
        return $this->entries('member = ?', [$member]);
    }

    #[Override]
    public function recognitionsBetween(string $by, string $member, string $day): array
    {
        return $this->entries('given_by = ? AND member = ? AND ledger_day = ? AND entry_type = ?', [$by, $member, $day, EntryType::Recognition->value]);
    }

    #[Override]
    public function membersRecognizedBy(string $by): array
    {
        $members = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT member FROM '.$this->table.' WHERE given_by = ? AND entry_type <> ? ORDER BY member',
            [$by, EntryType::Correction->value],
        );

        return array_map(fn (mixed $member): string => $this->text(['member' => $member], 'member'), $members);
    }

    #[Override]
    public function forgetBy(string $by): void
    {
        $this->connection->executeStatement('DELETE FROM '.$this->table.' WHERE given_by = ? AND entry_type <> ?', [$by, EntryType::Correction->value]);
    }

    #[Override]
    public function forgetMember(string $member): void
    {
        $this->connection->delete($this->table, ['member' => $member]);
    }

    /**
     * What the member gave, oldest first: recognitions, "not helpful" and corrections.
     *
     * @return list<Entry>
     */
    public function givenBy(string $member): array
    {
        return $this->entries('given_by = ?', [$member]);
    }

    /**
     * The corrections a moderator made stay, and name {@see self::ERASED} instead of them.
     */
    public function redactCorrector(string $by): void
    {
        $this->connection->update($this->table, ['given_by' => self::ERASED], ['given_by' => $by, 'entry_type' => EntryType::Correction->value]);
    }

    #[Override]
    public function latest(int $limit = 100): array
    {
        $rows = $this->connection->fetchAllAssociative($this->connection->getDatabasePlatform()->modifyLimitQuery(
            'SELECT given_by, member, ledger_day, COUNT(*) AS recognitions FROM '.$this->table.' WHERE annulled = 1 GROUP BY given_by, member, ledger_day ORDER BY ledger_day DESC, given_by, member',
            max(1, min(500, $limit)),
        ));

        return array_map(fn (array $row): SerialVote => new SerialVote($this->text($row, 'given_by'), $this->text($row, 'member'), $this->text($row, 'ledger_day'), $this->number($row, 'recognitions')), $rows);
    }

    /**
     * @param literal-string $where
     * @param list<string>   $parameters
     *
     * @return list<Entry>
     */
    private function entries(string $where, array $parameters): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE '.$where.' ORDER BY recorded_at, position', $parameters);

        return array_map($this->entry(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function entry(array $row): Entry
    {
        return new Entry(
            $this->text($row, 'entry_id'),
            EntryType::tryFrom($this->text($row, 'entry_type')) ?? throw StoredEntryUnreadable::column($this->table, 'entry_type'),
            $this->text($row, 'member'),
            $this->number($row, 'points'),
            1 === $this->number($row, 'capped'),
            $this->text($row, 'given_by'),
            ReputationTables::read($row['recorded_at'] ?? null, $this->table, 'recorded_at'),
            $this->text($row, 'ledger_day'),
            1 === $this->number($row, 'annulled'),
            $this->optional($row, 'kind'),
            $this->optional($row, 'subject'),
            $this->optional($row, 'reason'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        return $this->optional($row, $column) ?? throw StoredEntryUnreadable::column($this->table, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function optional(array $row, string $column): ?string
    {
        $value = $row[$column] ?? null;

        return null === $value || \is_string($value) ? $value : throw StoredEntryUnreadable::column($this->table, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function number(array $row, string $column): int
    {
        $value = $row[$column] ?? null;

        return \is_int($value) || (\is_string($value) && 1 === preg_match('/^-?\d{1,18}$/D', $value)) ? (int) $value : throw StoredEntryUnreadable::column($this->table, $column);
    }
}
