<?php

declare(strict_types=1);

namespace Phil\UserLists\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\Exception\NotSupported;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\Identifier;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\RepliesPolicy;
use Phil\UserLists\UserList;
use Phil\UserLists\Visibility;
use UnexpectedValueException;

/**
 * The lists and their members in three tables of a Doctrine DBAL connection: the lists, their members with their places,
 * and one row per owner that serialises the lists an owner makes.
 *
 * A bound is counted under a lock and by a statement of its own, after the lock: PostgreSQL's statement that waits for a
 * lock reads the rows of when it started, and MySQL reads a transaction's snapshot from its first plain read on. Called
 * inside a transaction that has read already, under MySQL's REPEATABLE READ, the count may miss what another request
 * wrote meanwhile.
 */
final readonly class DbalUserListsStore implements UserListsStoreInterface
{
    public const string TABLE = 'phil_user_list';

    private const string LIST_COLUMNS = 'id, owner_id, title, description, visibility, is_exclusive, replies_policy, created_at, updated_at';

    /** @var non-empty-string */
    private string $lists;

    /** @var non-empty-string */
    private string $members;

    /** @var non-empty-string */
    private string $owners;

    /**
     * @param string $table the lists' table; the members' and the owners' take its name followed by `_member` and `_owner`
     *
     * @throws InvalidUserList when the table name is not one
     */
    public function __construct(
        private Connection $connection,
        string $table = self::TABLE,
    ) {
        // 40 leaves room for the suffixes of the tables and indexes within PostgreSQL's 63 bytes.
        if (1 !== preg_match('/^[a-z_][a-z0-9_]{0,39}$/D', $table)) {
            throw InvalidUserList::because('A table name is up to 40 lowercase letters, digits or "_", not starting with a digit.');
        }

        $this->lists = $table;
        $this->members = $table.'_member';
        $this->owners = $table.'_owner';
    }

    /**
     * Adds the tables to a schema that lacks them: one a migration builds, or the one the ORM generates.
     */
    public function configureSchema(Schema $schema): Schema
    {
        $editor = $schema->edit();
        $changed = false;

        foreach ([$this->lists => $this->listsTable(...), $this->members => $this->membersTable(...), $this->owners => $this->ownersTable(...)] as $name => $table) {
            if (!$schema->hasTable($name)) {
                $editor->addTable($table());
                $changed = true;
            }
        }

        return $changed ? $editor->create() : $schema;
    }

    #[Override]
    public function find(string $list): ?UserList
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT %s FROM %s WHERE id = ?', self::LIST_COLUMNS, $this->lists), [$list]);

        return false === $row ? null : $this->list($row);
    }

    #[Override]
    public function add(UserList $list, int $maxLists): void
    {
        $this->connection->transactional(function (Connection $connection) use ($list, $maxLists): void {
            $this->lockOwner($connection, $list->owner);

            if ($this->count($connection, $this->lists, 'owner_id', $list->owner) >= $maxLists) {
                throw ListLimitReached::lists($list->owner, $maxLists);
            }

            $connection->insert($this->lists, $this->listRow($list) + ['id' => $list->id, 'owner_id' => $list->owner, 'created_at' => $list->createdAt], [
                'is_exclusive' => Types::BOOLEAN,
                'created_at' => Types::DATETIME_UTC_IMMUTABLE,
                'updated_at' => Types::DATETIME_UTC_IMMUTABLE,
            ]);
        });
    }

    #[Override]
    public function update(UserList $list): void
    {
        $this->connection->update($this->lists, $this->listRow($list), ['id' => $list->id], [
            'is_exclusive' => Types::BOOLEAN,
            'updated_at' => Types::DATETIME_UTC_IMMUTABLE,
        ]);
    }

    #[Override]
    public function delete(string $list): void
    {
        $this->connection->transactional(function (Connection $connection) use ($list): void {
            // The list first, as an addition locks it: both then wait for each other in the same order.
            $this->lockList($connection, $list);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id = ?', $this->members), [$list]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE id = ?', $this->lists), [$list]);
        });
    }

    #[Override]
    public function listsOf(string $owner): array
    {
        return array_map(
            $this->list(...),
            $this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s WHERE owner_id = ? ORDER BY created_at, id', self::LIST_COLUMNS, $this->lists), [$owner]),
        );
    }

    #[Override]
    public function addMembers(string $list, array $members, int $maxMembers): array
    {
        return $this->connection->transactional(function (Connection $connection) use ($list, $members, $maxMembers): array {
            if (!$this->lockList($connection, $list)) {
                throw ListNotFound::for($list);
            }

            $new = array_values(array_diff(array_unique($members), $this->membersAmong($list, $members)));

            if ([] === $new) {
                return [];
            }

            if ($this->count($connection, $this->members, 'list_id', $list) + \count($new) > $maxMembers) {
                throw ListLimitReached::members($list, $maxMembers);
            }

            $last = $this->number($connection->fetchOne(\sprintf('SELECT COALESCE(MAX(position), 0) FROM %s WHERE list_id = ?', $this->members), [$list]));

            foreach ($new as $member) {
                $connection->insert($this->members, ['list_id' => $list, 'member_id' => $member, 'position' => ++$last]);
            }

            return $new;
        });
    }

    #[Override]
    public function removeMember(string $list, string $member): void
    {
        $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id = ? AND member_id = ?', $this->members), [$list, $member]);
    }

    #[Override]
    public function membersAmong(string $list, array $members): array
    {
        if ([] === $members) {
            return [];
        }

        $found = $this->strings($this->connection->fetchFirstColumn(
            \sprintf('SELECT member_id FROM %s WHERE list_id = ? AND member_id IN (?)', $this->members),
            [$list, $members],
            [1 => ArrayParameterType::STRING],
        ));

        return array_values(array_intersect($members, $found));
    }

    #[Override]
    public function membersOf(string $list): array
    {
        return $this->strings($this->connection->fetchFirstColumn(\sprintf('SELECT member_id FROM %s WHERE list_id = ? ORDER BY position', $this->members), [$list]));
    }

    #[Override]
    public function countMembers(array $lists): array
    {
        if ([] === $lists) {
            return [];
        }

        $counts = array_fill_keys($lists, 0);

        $rows = $this->connection->fetchAllNumeric(
            \sprintf('SELECT list_id, COUNT(*) FROM %s WHERE list_id IN (?) GROUP BY list_id', $this->members),
            [$lists],
            [ArrayParameterType::STRING],
        );

        foreach ($rows as [$list, $count]) {
            $counts[$this->string($list)] = $this->number($count);
        }

        return $counts;
    }

    #[Override]
    public function membersOfLists(array $lists): array
    {
        if ([] === $lists) {
            return [];
        }

        return $this->strings($this->connection->fetchFirstColumn(
            \sprintf('SELECT DISTINCT member_id FROM %s WHERE list_id IN (?)', $this->members),
            [$lists],
            [ArrayParameterType::STRING],
        ));
    }

    #[Override]
    public function listsContaining(string $owner, string $member): array
    {
        return $this->strings($this->connection->fetchFirstColumn(
            \sprintf('SELECT l.id FROM %s l INNER JOIN %s m ON m.list_id = l.id WHERE l.owner_id = ? AND m.member_id = ? ORDER BY l.created_at, l.id', $this->lists, $this->members),
            [$owner, $member],
        ));
    }

    #[Override]
    public function forget(string $member): void
    {
        $this->connection->transactional(function (Connection $connection) use ($member): void {
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id IN (SELECT id FROM %s WHERE owner_id = ?)', $this->members, $this->lists), [$member]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE owner_id = ?', $this->lists), [$member]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE member_id = ?', $this->members), [$member]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE owner_id = ?', $this->owners), [$member]);
        });
    }

    /**
     * Locks the owner's row, written the first time they make a list: the lists an owner makes then wait for one
     * another, from their first on, where locking their lists would leave the first ones free.
     */
    private function lockOwner(Connection $connection, string $owner): void
    {
        if ($this->lockRow($connection, $this->owners, 'owner_id', $owner)) {
            return;
        }

        try {
            // A savepoint inside the transaction: PostgreSQL would refuse every later statement of a transaction whose
            // statement failed.
            $connection->transactional(fn (Connection $connection): int|string => $connection->insert($this->owners, ['owner_id' => $owner]));
        } catch (UniqueConstraintViolationException) {
            // Another request wrote it first; the lock below waits for it.
        }

        $this->lockRow($connection, $this->owners, 'owner_id', $owner);
    }

    private function lockList(Connection $connection, string $list): bool
    {
        return $this->lockRow($connection, $this->lists, 'id', $list);
    }

    /**
     * Locks a row until the transaction ends, and says whether there was one.
     *
     * @param non-empty-string $table
     */
    private function lockRow(Connection $connection, string $table, string $column, string $value): bool
    {
        $read = $connection->createQueryBuilder()->select($column)->from($table)->where($column.' = ?');

        try {
            $sql = (clone $read)->forUpdate()->getSQL();
        } catch (NotSupported) {
            // SQLite has no row lock: the first write of a transaction locks the whole database.
            $sql = $read->getSQL();
        }

        return false !== $connection->fetchOne($sql, [$value]);
    }

    private function count(Connection $connection, string $table, string $column, string $value): int
    {
        return $this->number($connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $table, $column), [$value]));
    }

    /**
     * What a change of definition writes of a list.
     *
     * @return array<string, mixed>
     */
    private function listRow(UserList $list): array
    {
        return [
            'title' => $list->definition->title,
            'description' => $list->definition->description,
            'visibility' => $list->definition->visibility->value,
            'is_exclusive' => $list->definition->exclusive,
            'replies_policy' => $list->definition->repliesPolicy->value,
            'updated_at' => $list->updatedAt,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function list(array $row): UserList
    {
        $visibility = Visibility::tryFrom($this->string($row['visibility'])) ?? throw new UnexpectedValueException('The visibility of a stored list is unknown.');
        $repliesPolicy = RepliesPolicy::tryFrom($this->string($row['replies_policy'])) ?? throw new UnexpectedValueException('The replies policy of a stored list is unknown.');

        return new UserList(
            $this->string($row['id']),
            $this->string($row['owner_id']),
            new ListDefinition($this->string($row['title']), $this->string($row['description']), $visibility, true === $this->connection->convertToPHPValue($row['is_exclusive'], Types::BOOLEAN), $repliesPolicy),
            $this->instant($row['created_at']),
            $this->instant($row['updated_at']),
        );
    }

    private function instant(mixed $value): DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);

        return $instant instanceof DateTimeImmutable ? $instant : throw new UnexpectedValueException('An instant of a stored list is not one.');
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<string>
     */
    private function strings(array $values): array
    {
        return array_map($this->string(...), $values);
    }

    private function string(mixed $value): string
    {
        return \is_string($value) ? $value : throw new UnexpectedValueException('A text column of a stored list is not text.');
    }

    private function number(mixed $value): int
    {
        return \is_int($value) || \is_string($value) && 1 === preg_match('/^\d+$/D', $value) ? (int) $value : throw new UnexpectedValueException('A count of stored lists is not a whole number.');
    }

    private function listsTable(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->lists)
            ->setColumns(
                $this->listIdColumn('id'),
                $this->memberColumn('owner_id'),
                Column::editor()->setUnquotedName('title')->setTypeName(Types::STRING)->setLength(ListDefinition::MAX_TITLE_LENGTH)->create(),
                Column::editor()->setUnquotedName('description')->setTypeName(Types::STRING)->setLength(ListDefinition::MAX_DESCRIPTION_LENGTH)->create(),
                Column::editor()->setUnquotedName('visibility')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('is_exclusive')->setTypeName(Types::BOOLEAN)->create(),
                Column::editor()->setUnquotedName('replies_policy')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('updated_at')->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(Index::editor()->setUnquotedName($this->lists.'_by_owner')->setUnquotedColumnNames('owner_id', 'created_at')->create())
            ->create();
    }

    private function membersTable(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->members)
            ->setColumns(
                $this->listIdColumn('list_id'),
                $this->memberColumn('member_id'),
                Column::editor()->setUnquotedName('position')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('list_id', 'member_id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName($this->members.'_by_member')->setUnquotedColumnNames('member_id')->create(),
                Index::editor()->setUnquotedName($this->members.'_by_position')->setUnquotedColumnNames('list_id', 'position')->create(),
            )
            ->create();
    }

    private function ownersTable(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->owners)
            ->setColumns($this->memberColumn('owner_id'))
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('owner_id')->create())
            ->create();
    }

    /**
     * A ULID: ASCII, compared byte for byte.
     *
     * @param non-empty-string $name
     */
    private function listIdColumn(string $name): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(26);

        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $column->setCharset('ascii')->setCollation('ascii_bin');
        }

        return $column->create();
    }

    /**
     * A member's identifier: printable UTF-8, compared byte for byte, MySQL's default collation being blind to case.
     *
     * @param non-empty-string $name
     */
    private function memberColumn(string $name): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(Identifier::MAX_MEMBER_LENGTH);

        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }
}
