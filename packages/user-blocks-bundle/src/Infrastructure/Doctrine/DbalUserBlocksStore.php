<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use JsonException;
use Override;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\Exception\UserBlocksExceptionInterface;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocksBundle\Application\Exception\StoredBlockUnreadable;

/**
 * The members' measures and keyword filters in the two tables of {@see UserBlocksTables}, on any platform Doctrine DBAL
 * supports.
 *
 * Each question of phil/user-blocks is one statement: a mention checks one pair of rows, and the recipients of a
 * notification take one statement per question whatever their number. A save is an `UPDATE`; when no row exists yet,
 * an `INSERT`, and when a concurrent request inserted it first — the unique index refuses the second —, the `UPDATE`
 * again. The `INSERT` runs in a transaction of its own, a savepoint when the application's is open, so that the refusal
 * does not abort the application's transaction on PostgreSQL. The role of the application needs `SELECT`, `INSERT`,
 * `UPDATE` and `DELETE` on both tables.
 */
final readonly class DbalUserBlocksStore implements UserBlocksStoreInterface
{
    private const string RESTRICTION_COLUMNS = 'owner, target, level, since, ends_at';

    private const string FILTER_COLUMNS = 'owner, filter_id, definition, since, ends_at';

    private string $restrictions;

    private string $filters;

    public function __construct(
        private Connection $connection,
        string $prefix = UserBlocksTables::DEFAULT_PREFIX,
    ) {
        $this->restrictions = UserBlocksTables::restrictions($prefix);
        $this->filters = UserBlocksTables::filters($prefix);
    }

    #[Override]
    public function find(string $owner, Target $target): ?Restriction
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::RESTRICTION_COLUMNS.' FROM '.$this->restrictions.' WHERE owner = ? AND target = ?',
            [$owner, $target->key()],
        );

        return false === $row ? null : $this->restriction($row);
    }

    #[Override]
    public function save(Restriction $restriction): void
    {
        $key = ['owner' => $restriction->owner, 'target' => $restriction->target->key()];
        $values = [
            'level' => $restriction->level->value,
            'since' => UserBlocksTables::write($restriction->since),
            'ends_at' => $restriction->until instanceof DateTimeImmutable ? UserBlocksTables::write($restriction->until) : null,
        ];

        $this->upsert($this->restrictions, $key, $values);
    }

    #[Override]
    public function remove(string $owner, Target $target): void
    {
        $this->connection->delete($this->restrictions, ['owner' => $owner, 'target' => $target->key()]);
    }

    #[Override]
    public function restrictionsOf(string $owner): array
    {
        return $this->restrictionList(
            'SELECT '.self::RESTRICTION_COLUMNS.' FROM '.$this->restrictions.' WHERE owner = ? ORDER BY id',
            [$owner],
        );
    }

    #[Override]
    public function countRestrictionsOf(string $owner): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM '.$this->restrictions.' WHERE owner = ?', [$owner]);

        return is_numeric($count) ? (int) $count : 0;
    }

    #[Override]
    public function between(string $member, string $other): array
    {
        return $this->restrictionList(
            'SELECT '.self::RESTRICTION_COLUMNS.' FROM '.$this->restrictions.' WHERE (owner = ? AND target = ?) OR (owner = ? AND target = ?) ORDER BY id',
            [$member, Target::member($other)->key(), $other, Target::member($member)->key()],
        );
    }

    #[Override]
    public function restrictionsOn(array $targets, array $owners): array
    {
        // An empty list expands to IN (NULL), which matches no row.
        return $this->restrictionList(
            'SELECT '.self::RESTRICTION_COLUMNS.' FROM '.$this->restrictions.' WHERE owner IN (?) AND target IN (?) ORDER BY id',
            [$owners, array_map(static fn (Target $target): string => $target->key(), $targets)],
            [ArrayParameterType::STRING, ArrayParameterType::STRING],
        );
    }

    #[Override]
    public function findFilter(string $owner, string $id): ?KeywordFilter
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::FILTER_COLUMNS.' FROM '.$this->filters.' WHERE owner = ? AND filter_id = ?',
            [$owner, $id],
        );

        return false === $row ? null : $this->filter($row);
    }

    #[Override]
    public function saveFilter(KeywordFilter $filter): void
    {
        $key = ['owner' => $filter->owner, 'filter_id' => $filter->id];
        $values = [
            'definition' => json_encode($filter->definition->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'since' => UserBlocksTables::write($filter->since),
            'ends_at' => $filter->until instanceof DateTimeImmutable ? UserBlocksTables::write($filter->until) : null,
        ];

        $this->upsert($this->filters, $key, $values);
    }

    #[Override]
    public function removeFilter(string $owner, string $id): void
    {
        $this->connection->delete($this->filters, ['owner' => $owner, 'filter_id' => $id]);
    }

    #[Override]
    public function filtersOf(string $owner): array
    {
        return $this->filterList('SELECT '.self::FILTER_COLUMNS.' FROM '.$this->filters.' WHERE owner = ? ORDER BY id', [$owner]);
    }

    #[Override]
    public function filtersFor(array $owners): array
    {
        return $this->filterList(
            'SELECT '.self::FILTER_COLUMNS.' FROM '.$this->filters.' WHERE owner IN (?) ORDER BY id',
            [$owners],
            [ArrayParameterType::STRING],
        );
    }

    #[Override]
    public function forget(string $member): void
    {
        $this->connection->transactional(function (Connection $connection) use ($member): void {
            $connection->executeStatement('DELETE FROM '.$this->restrictions.' WHERE owner = ? OR target = ?', [$member, Target::member($member)->key()]);
            $connection->delete($this->filters, ['owner' => $member]);
        });
    }

    #[Override]
    public function purgeExpired(DateTimeImmutable $now): int
    {
        $moment = UserBlocksTables::write($now);

        return $this->connection->transactional(fn (Connection $connection): int => (int) $connection->executeStatement('DELETE FROM '.$this->restrictions.' WHERE ends_at <= ?', [$moment])
            + (int) $connection->executeStatement('DELETE FROM '.$this->filters.' WHERE ends_at <= ?', [$moment]));
    }

    /**
     * @param non-empty-string     $table
     * @param array<string, mixed> $key
     * @param array<string, mixed> $values
     */
    private function upsert(string $table, array $key, array $values): void
    {
        if ($this->connection->update($table, $values, $key) > 0) {
            return;
        }

        try {
            // A savepoint inside the application's transaction, which PostgreSQL would abort on the refused INSERT.
            $this->connection->transactional(static fn (Connection $connection): int|string => $connection->insert($table, $key + $values));
        } catch (UniqueConstraintViolationException) {
            // A concurrent save inserted the row first, or the row already held these very values.
            $this->connection->update($table, $values, $key);
        }
    }

    /**
     * @param list<mixed>                      $params
     * @param list<ArrayParameterType::STRING> $types
     *
     * @return list<Restriction>
     */
    private function restrictionList(string $sql, array $params, array $types = []): array
    {
        return array_map($this->restriction(...), $this->connection->fetchAllAssociative($sql, $params, $types));
    }

    /**
     * @param list<mixed>                      $params
     * @param list<ArrayParameterType::STRING> $types
     *
     * @return list<KeywordFilter>
     */
    private function filterList(string $sql, array $params, array $types = []): array
    {
        return array_map($this->filter(...), $this->connection->fetchAllAssociative($sql, $params, $types));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function restriction(array $row): Restriction
    {
        $level = RestrictionLevel::tryFrom($this->text($row, 'level', $this->restrictions));

        if (!$level instanceof RestrictionLevel) {
            throw StoredBlockUnreadable::column($this->restrictions, 'level');
        }

        return new Restriction(
            $this->text($row, 'owner', $this->restrictions),
            $this->target($this->text($row, 'target', $this->restrictions)),
            $level,
            UserBlocksTables::read($row['since'], $this->restrictions, 'since'),
            null === $row['ends_at'] ? null : UserBlocksTables::read($row['ends_at'], $this->restrictions, 'ends_at'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function filter(array $row): KeywordFilter
    {
        try {
            $data = json_decode($this->text($row, 'definition', $this->filters), true, 8, \JSON_THROW_ON_ERROR);
            $definition = FilterDefinition::fromArray(\is_array($data) ? $data : []);
        } catch (JsonException|UserBlocksExceptionInterface $exception) {
            throw StoredBlockUnreadable::column($this->filters, 'definition', $exception);
        }

        return new KeywordFilter(
            $this->text($row, 'filter_id', $this->filters),
            $this->text($row, 'owner', $this->filters),
            $definition,
            UserBlocksTables::read($row['since'], $this->filters, 'since'),
            null === $row['ends_at'] ? null : UserBlocksTables::read($row['ends_at'], $this->filters, 'ends_at'),
        );
    }

    private function target(string $key): Target
    {
        [$kind, $value] = explode(':', $key, 2) + [1 => ''];
        $kind = TargetKind::tryFrom($kind);

        try {
            if ($kind instanceof TargetKind) {
                return Target::of($kind, $value);
            }
        } catch (UserBlocksExceptionInterface $userBlocksException) {
            throw StoredBlockUnreadable::column($this->restrictions, 'target', $userBlocksException);
        }

        throw StoredBlockUnreadable::column($this->restrictions, 'target');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column, string $table): string
    {
        $value = $row[$column] ?? null;

        if (!\is_string($value)) {
            throw StoredBlockUnreadable::column($table, $column);
        }

        return $value;
    }
}
