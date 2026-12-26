<?php

declare(strict_types=1);

namespace Phil\ResourcePermissions\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\TupleScope;
use Phil\ResourcePermissions\Contract\TupleStore;
use Phil\ResourcePermissions\Exception\InvalidRelation;
use Phil\ResourcePermissions\Exception\UnscopedTuples;
use Phil\ResourcePermissions\Model\SubjectType;
use Phil\ResourcePermissions\Partition;
use Phil\ResourcePermissions\RelationTuple;
use Phil\ResourcePermissions\SinglePartition;
use Phil\ResourcePermissions\Subject;
use Psr\Clock\ClockInterface;
use UnexpectedValueException;

/**
 * The tuples in one table of a Doctrine DBAL connection, on PostgreSQL, MySQL, MariaDB or SQLite: one row per
 * partition, object, relation and subject, with its expiry as a Unix timestamp or null.
 *
 * Every statement names the partition of the scope, asked for on each call: a tuple of one partition never matches,
 * lists, forgets or purges in another, and a scope without a partition fails the call before any statement. The
 * primary key, partition first, reads the tuples of an object — a check —, a second index the tuples of a subject — a
 * listing, or forgetting a member —, a third the expired tuples. Identifiers compare byte by byte: the columns take a
 * binary collation without padding on MySQL and MariaDB and the `C` collation of PostgreSQL, so that `member:Ann` is
 * never `member:ann` nor `member:Ann `. Every read keeps only the rows whose partition and identifiers are the ones it
 * asked for, byte for byte, so that a table still under a collation that folds case or pads with spaces never applies a
 * tuple to another resource; kinds and relations need no such check, a row whose names break their rule failing to be
 * read. Every read leaves out the tuples that have expired by the clock; `purgeExpired()` deletes them.
 */
final readonly class DbalTupleStore implements TupleStore
{
    public const string TABLE = 'phil_relation_tuple';

    public const int MAX_MATCHING = 256;

    private const string COLUMNS = 'scope, object_kind, object_id, relation, subject_kind, subject_id, subject_relation, expires_at';

    /** @var non-empty-string */
    private string $table;

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        string $table = self::TABLE,
        private TupleScope $scope = new SinglePartition(),
    ) {
        if (1 !== preg_match('/^[a-z_][a-z0-9_]{0,62}$/D', $table, $matches)) {
            throw InvalidRelation::because(\sprintf('"%s" is not a table name: up to 63 lowercase letters, digits or "_", not starting with a digit.', $table));
        }

        $this->table = $matches[0];
    }

    /**
     * Adds the table to a schema that lacks it: the one the ORM generates, through `TupleSchemaListener`, or one a
     * migration builds.
     */
    public function configureSchema(Schema $schema): Schema
    {
        if ($schema->hasTable($this->table)) {
            return $schema;
        }

        return $schema->edit()->addTable($this->tableDefinition())->create();
    }

    /**
     * The statements that bring the connection's table to this version's definition: the table when it is missing,
     * the changes when it is older — the `scope` column, whose default puts every row already there in the default
     * partition, and the key and indexes that start with it —, nothing when it is current. A migration runs them.
     *
     * @return list<string>
     */
    public function schemaUpdate(): array
    {
        $manager = $this->connection->createSchemaManager();
        $platform = $this->connection->getDatabasePlatform();

        if (!$manager->tableExists($this->table)) {
            return $platform->getCreateTableSQL($this->tableDefinition());
        }

        $diff = $manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($this->table), $this->tableDefinition());

        return $diff->isEmpty() ? [] : $platform->getAlterTableSQL($diff);
    }

    #[Override]
    public function update(array $delete, array $write): void
    {
        $partition = $this->partition();

        $this->connection->transactional(function () use ($partition, $delete, $write): void {
            $this->write($partition, $delete, $write);
        });
    }

    #[Override]
    public function replace(ResourceReference $object, array $clear, array $write): void
    {
        $partition = $this->partition();

        $this->connection->transactional(function () use ($partition, $object, $clear, $write): void {
            $this->lock($partition, $object);

            foreach ($clear as $relation => $types) {
                $this->clear($partition, $object, $relation, $types);
            }

            $this->write($partition, [], $write);
        });
    }

    #[Override]
    public function matching(ResourceReference $object, array $relations, array $subjects): array
    {
        if (\count($subjects) > self::MAX_MATCHING || \count($relations) > self::MAX_MATCHING) {
            throw InvalidRelation::because(\sprintf('A match reads at most %d relations and %d subjects.', self::MAX_MATCHING, self::MAX_MATCHING));
        }

        $partition = $this->partition();
        $conditions = [];
        $parameters = [$partition, $object->key, $object->id, $relations, $this->now()];
        $types = [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ArrayParameterType::STRING, ParameterType::INTEGER];

        foreach ($subjects as $subject) {
            $conditions[] = '(subject_kind = ? AND subject_id = ? AND subject_relation = ?)';
            $parameters[] = $subject->reference->key;
            $parameters[] = $subject->reference->id;
            $parameters[] = $subject->relation ?? '';
            $types[] = ParameterType::STRING;
            $types[] = ParameterType::STRING;
            $types[] = ParameterType::STRING;
        }

        $tuples = $this->tuples(
            $partition,
            \sprintf('SELECT %s FROM %s WHERE scope = ? AND object_kind = ? AND object_id = ? AND relation IN (?) AND (expires_at IS NULL OR expires_at > ?) AND (%s) ORDER BY relation, subject_kind, subject_id, subject_relation', self::COLUMNS, $this->table, implode(' OR ', $conditions)),
            $parameters,
            $types,
        );

        return array_values(array_filter($tuples, static fn (RelationTuple $tuple): bool => $tuple->object->equals($object) && [] !== array_filter($subjects, $tuple->subject->equals(...))));
    }

    #[Override]
    public function subjects(ResourceReference $object, string $relation, int $limit, bool $setsOnly = false): array
    {
        $partition = $this->partition();
        $tuples = $this->tuples(
            $partition,
            \sprintf(
                'SELECT %s FROM %s WHERE scope = ? AND object_kind = ? AND object_id = ? AND relation = ? AND (expires_at IS NULL OR expires_at > ?)%s ORDER BY subject_kind, subject_id, subject_relation',
                self::COLUMNS,
                $this->table,
                $setsOnly ? " AND subject_relation <> ''" : '',
            ),
            [$partition, $object->key, $object->id, $relation, $this->now()],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
            $limit,
        );

        return array_values(array_filter($tuples, static fn (RelationTuple $tuple): bool => $tuple->object->equals($object)));
    }

    #[Override]
    public function objects(string $kind, string $relation, Subject $subject, int $limit): array
    {
        $partition = $this->partition();
        $tuples = $this->tuples(
            $partition,
            \sprintf('SELECT %s FROM %s WHERE scope = ? AND subject_kind = ? AND subject_id = ? AND subject_relation = ? AND object_kind = ? AND relation = ? AND (expires_at IS NULL OR expires_at > ?) ORDER BY object_id', self::COLUMNS, $this->table),
            [$partition, $subject->reference->key, $subject->reference->id, $subject->relation ?? '', $kind, $relation, $this->now()],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
            $limit,
        );

        return array_values(array_filter($tuples, static fn (RelationTuple $tuple): bool => $tuple->subject->equals($subject)));
    }

    #[Override]
    public function forget(ResourceReference $object): int
    {
        $partition = $this->partition();

        return $this->connection->transactional(fn (Connection $connection): int => $this->count($connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE scope = ? AND object_kind = ? AND object_id = ?', $this->table),
            [$partition, $object->key, $object->id],
        )) + $this->count($connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE scope = ? AND subject_kind = ? AND subject_id = ?', $this->table),
            [$partition, $object->key, $object->id],
        )));
    }

    #[Override]
    public function purgeExpired(): int
    {
        return $this->count($this->connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE scope = ? AND expires_at <= ?', $this->table),
            [$this->partition(), $this->now()],
            [ParameterType::STRING, ParameterType::INTEGER],
        ));
    }

    /**
     * Holds `$object` until the transaction ends, on every server and without a table of locks: a row no tuple can have —
     * its relation is empty — is inserted then deleted, and the primary key makes any other transaction inserting it wait.
     * `ON DUPLICATE KEY UPDATE` has those that wait on MySQL and MariaDB ask for an exclusive lock at once; a plain
     * insert would first share one, and three of them would deadlock.
     */
    private function lock(string $partition, ResourceReference $object): void
    {
        $row = [$partition, $object->key, $object->id];
        $this->connection->executeStatement(
            \sprintf("INSERT INTO %s (%s) VALUES (?, ?, ?, '', '', '', '', NULL)%s", $this->table, self::COLUMNS, $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform ? ' ON DUPLICATE KEY UPDATE expires_at = NULL' : ''),
            $row,
        );
        $this->connection->executeStatement(\sprintf("DELETE FROM %s WHERE scope = ? AND object_kind = ? AND object_id = ? AND relation = ''", $this->table), $row);
    }

    /**
     * @param list<SubjectType>|null $types every subject when null
     */
    private function clear(string $partition, ResourceReference $object, string $relation, ?array $types): void
    {
        $sql = \sprintf('DELETE FROM %s WHERE scope = ? AND object_kind = ? AND object_id = ? AND relation = ?', $this->table);
        $parameters = [$partition, $object->key, $object->id, $relation];

        if (null === $types) {
            $this->connection->executeStatement($sql, $parameters);

            return;
        }

        foreach ($types as $type) {
            $this->connection->executeStatement(
                $sql.' AND subject_kind = ? AND subject_relation = ?'.(null === $type->relation ? \sprintf(" AND subject_id %s '%s'", $type->every ? '=' : '<>', Subject::EVERY) : ''),
                [...$parameters, $type->kind, $type->relation ?? ''],
            );
        }
    }

    /**
     * @param list<RelationTuple> $delete
     * @param list<RelationTuple> $write
     */
    private function write(string $partition, array $delete, array $write): void
    {
        foreach ([...$delete, ...$write] as $tuple) {
            $this->connection->executeStatement(
                \sprintf('DELETE FROM %s WHERE scope = ? AND object_kind = ? AND object_id = ? AND relation = ? AND subject_kind = ? AND subject_id = ? AND subject_relation = ?', $this->table),
                [$partition, ...$this->key($tuple)],
            );
        }

        foreach ($write as $tuple) {
            $this->connection->executeStatement(
                \sprintf('INSERT INTO %s (%s) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $this->table, self::COLUMNS),
                [$partition, ...$this->key($tuple), $tuple->expiresAt?->getTimestamp()],
                [...array_pad([], 7, ParameterType::STRING), null === $tuple->expiresAt ? ParameterType::NULL : ParameterType::INTEGER],
            );
        }
    }

    /**
     * @return list<string>
     */
    private function key(RelationTuple $tuple): array
    {
        return [$tuple->object->key, $tuple->object->id, $tuple->relation, $tuple->subject->reference->key, $tuple->subject->reference->id, $tuple->subject->relation ?? ''];
    }

    /**
     * The partition of this call, by the rule of `Partition`.
     *
     * @throws UnscopedTuples when the scope has none
     */
    private function partition(): string
    {
        return Partition::check($this->scope->partition());
    }

    private function count(int|string $rows): int
    {
        return (int) $rows;
    }

    private function text(mixed $value): string
    {
        if (!\is_string($value)) {
            throw new UnexpectedValueException('A column of a relation tuple is not text.');
        }

        return $value;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    /**
     * The tuples of the rows read in `$partition`, byte for byte: a row another partition's name folds into is left out.
     *
     * @param list<mixed>                            $parameters
     * @param list<ParameterType|ArrayParameterType> $types
     *
     * @return list<RelationTuple>
     */
    private function tuples(string $partition, string $sql, array $parameters, array $types, ?int $limit = null): array
    {
        if (null !== $limit) {
            $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery($sql, $limit);
        }

        $tuples = [];

        foreach ($this->connection->fetchAllAssociative($sql, $parameters, $types) as $row) {
            if ($this->text($row['scope']) !== $partition) {
                continue;
            }

            $subject = ResourceReference::of($this->text($row['subject_kind']), $this->text($row['subject_id']));
            $relation = $this->text($row['subject_relation']);
            $expires = $row['expires_at'];

            $tuples[] = new RelationTuple(
                ResourceReference::of($this->text($row['object_kind']), $this->text($row['object_id'])),
                $this->text($row['relation']),
                match (true) {
                    '' !== $relation => Subject::set($subject, $relation),
                    Subject::EVERY === $subject->id => Subject::every($subject->key),
                    default => Subject::of($subject),
                },
                null === $expires ? null : new DateTimeImmutable('@'.(is_numeric($expires) ? (int) $expires : throw new UnexpectedValueException('The expiry of a relation tuple is not a number.'))),
            );
        }

        return $tuples;
    }

    /**
     * A text column that compares byte by byte on the connection's platform. On MySQL and MariaDB, a column of names —
     * kinds and relations, lowercase ASCII without spaces by their rule — takes the ASCII character set, a byte per
     * character, so that the primary key stays within the 3,072 bytes an index key may hold; any other takes `utf8mb4`
     * in a collation that does not pad: `utf8mb4_bin` compares `1` and `1 ` as equal. `utf8mb4_0900_bin` needs MySQL
     * 8.0.17 or later.
     *
     * @param non-empty-string $name
     */
    private function textColumn(string $name, int $length, bool $ascii = false): ColumnEditor
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length);
        $platform = $this->connection->getDatabasePlatform();

        if ($platform instanceof AbstractMySQLPlatform) {
            $column->setCharset($ascii ? 'ascii' : 'utf8mb4')->setCollation(match (true) {
                $ascii => 'ascii_bin',
                $platform instanceof MariaDBPlatform => 'utf8mb4_nopad_bin',
                default => 'utf8mb4_0900_bin',
            });
        } elseif ($platform instanceof PostgreSQLPlatform) {
            $column->setCollation('C');
        }

        return $column;
    }

    private function tableDefinition(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->table)
            ->setColumns(
                $this->textColumn('scope', Partition::MAX_LENGTH)->setDefaultValue(Partition::DEFAULT)->create(),
                $this->textColumn('object_kind', 64, true)->create(),
                $this->textColumn('object_id', 255)->create(),
                $this->textColumn('relation', 64, true)->create(),
                $this->textColumn('subject_kind', 64, true)->create(),
                $this->textColumn('subject_id', 255)->create(),
                $this->textColumn('subject_relation', 64, true)->create(),
                Column::editor()->setUnquotedName('expires_at')->setTypeName(Types::BIGINT)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('scope', 'object_kind', 'object_id', 'relation', 'subject_kind', 'subject_id', 'subject_relation')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName($this->table.'_subject')->setUnquotedColumnNames('scope', 'subject_kind', 'subject_id', 'subject_relation', 'object_kind', 'relation')->create(),
                Index::editor()->setUnquotedName($this->table.'_expires_at')->setUnquotedColumnNames('scope', 'expires_at')->create(),
            )
            ->create();
    }
}
