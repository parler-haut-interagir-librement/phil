<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\Exception\NotSupported;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedLists\Identifier;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use UnexpectedValueException;

/**
 * The lists, their collaborators and their entries in four tables of a Doctrine DBAL connection: the lists, their
 * collaborators and their entries with their places, and one row per owner that serialises the lists an owner makes.
 *
 * A bound is counted under a lock and by a statement of its own, after the lock: PostgreSQL's statement that waits for a
 * lock reads the rows of when it started, and MySQL reads a transaction's snapshot from its first plain read on. Called
 * inside a transaction that has read already, under MySQL's REPEATABLE READ, the count may miss what another request
 * wrote meanwhile; the unique key of an item on a list still refuses it twice.
 */
final readonly class DbalCuratedListsStore implements CuratedListsStoreInterface
{
    public const string TABLE = 'phil_curated_list';

    private const string LIST_COLUMNS = 'l.id, l.owner_id, l.title, l.description, l.access, l.ranked, l.created_at, l.updated_at';

    private const string ENTRY_COLUMNS = 'id, list_id, item_type, item_id, note, note_by, added_by, added_at, updated_at';

    /** @var non-empty-string */
    private string $lists;

    /** @var non-empty-string */
    private string $collaborators;

    /** @var non-empty-string */
    private string $entries;

    /** @var non-empty-string */
    private string $owners;

    /**
     * @param string $table the lists' table; the others take its name followed by `_collaborator`, `_entry` and `_owner`
     *
     * @throws InvalidCuratedList when the table name is not one
     */
    public function __construct(
        private Connection $connection,
        string $table = self::TABLE,
    ) {
        // 40 leaves room for the suffixes of the tables and indexes within PostgreSQL's 63 bytes.
        if (1 !== preg_match('/^[a-z_][a-z0-9_]{0,39}$/D', $table)) {
            throw InvalidCuratedList::because('A table name is up to 40 lowercase letters, digits or "_", not starting with a digit.');
        }

        $this->lists = $table;
        $this->collaborators = $table.'_collaborator';
        $this->entries = $table.'_entry';
        $this->owners = $table.'_owner';
    }

    /**
     * Adds the tables to a schema that lacks them, and the columns later versions add to two of them: a schema a
     * migration builds, or the one the ORM generates.
     */
    public function configureSchema(Schema $schema): Schema
    {
        $editor = $schema->edit();
        $changed = false;

        foreach ([
            $this->lists => $this->listsTable(...),
            $this->collaborators => $this->collaboratorsTable(...),
            $this->entries => $this->entriesTable(...),
            $this->owners => $this->ownersTable(...),
        ] as $name => $table) {
            if (!$schema->hasTable($name)) {
                $editor->addTable($table());
                $changed = true;
            }
        }

        foreach ([[$this->entries, $this->noteByColumn()], [$this->collaborators, $this->invitedAtColumn()]] as [$name, $column]) {
            if ($schema->hasTable($name) && !$schema->getTable($name)->hasColumn($column->getObjectName()->toString())) {
                $editor->modifyTableByUnquotedName($name, static function (TableEditor $table) use ($column): void {
                    $table->addColumn($column);
                });
                $changed = true;
            }
        }

        return $changed ? $editor->create() : $schema;
    }

    #[Override]
    public function find(string $list): ?CuratedList
    {
        return $this->listsWhere('l.id = ?', [$list])[0] ?? null;
    }

    #[Override]
    public function add(CuratedList $list, int $maxLists): void
    {
        $this->connection->transactional(function (Connection $connection) use ($list, $maxLists): void {
            $this->lockOwner($connection, $list->owner);

            if ($this->count($connection, $this->lists, 'owner_id', $list->owner) >= $maxLists) {
                throw ListLimitReached::lists($list->owner, $maxLists);
            }

            $connection->insert($this->lists, [
                'id' => $list->id,
                'owner_id' => $list->owner,
                'title' => $list->definition->title,
                'description' => $list->definition->description,
                'access' => $list->definition->access->value,
                'ranked' => $list->definition->ranked,
                'created_at' => $list->createdAt,
                'updated_at' => $list->updatedAt,
            ], ['ranked' => Types::BOOLEAN, 'created_at' => Types::DATETIME_UTC_IMMUTABLE, 'updated_at' => Types::DATETIME_UTC_IMMUTABLE]);
        });
    }

    #[Override]
    public function update(CuratedList $list): void
    {
        $this->connection->update($this->lists, [
            'title' => $list->definition->title,
            'description' => $list->definition->description,
            'access' => $list->definition->access->value,
            'ranked' => $list->definition->ranked,
            'updated_at' => $list->updatedAt,
        ], ['id' => $list->id], ['ranked' => Types::BOOLEAN, 'updated_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function invite(string $list, string $member, int $maxCollaborators, DateTimeImmutable $at): bool
    {
        return $this->connection->transactional(function (Connection $connection) use ($list, $member, $maxCollaborators, $at): bool {
            if (!$this->lockList($connection, $list)) {
                throw ListNotFound::for($list);
            }

            if (false !== $connection->fetchOne(\sprintf('SELECT member_id FROM %s WHERE list_id = ? AND member_id = ?', $this->collaborators), [$list, $member])) {
                return false;
            }

            if ($this->count($connection, $this->collaborators, 'list_id', $list) >= $maxCollaborators) {
                throw ListLimitReached::collaborators($list, $maxCollaborators);
            }

            $connection->insert($this->collaborators, ['list_id' => $list, 'member_id' => $member, 'position' => $this->lastPosition($connection, $this->collaborators, $list) + 1, 'invited_at' => $at], ['invited_at' => Types::DATETIME_UTC_IMMUTABLE]);

            return true;
        });
    }

    #[Override]
    public function acceptInvitation(string $list, string $member, DateTimeImmutable $at): bool
    {
        return $this->connection->transactional(function (Connection $connection) use ($list, $member, $at): bool {
            $this->lockList($connection, $list);

            if ($connection->executeStatement(
                \sprintf('UPDATE %s SET invited_at = NULL, position = ? WHERE list_id = ? AND member_id = ? AND invited_at IS NOT NULL', $this->collaborators),
                [$this->lastPosition($connection, $this->collaborators, $list) + 1, $list, $member],
            ) < 1) {
                return false;
            }

            $this->touch($connection, $list, $at);

            return true;
        });
    }

    #[Override]
    public function removeInvitation(string $list, string $member): bool
    {
        return $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id = ? AND member_id = ? AND invited_at IS NOT NULL', $this->collaborators), [$list, $member]) > 0;
    }

    #[Override]
    public function removeCollaborator(string $list, string $member, DateTimeImmutable $at): bool
    {
        return $this->connection->transactional(function (Connection $connection) use ($list, $member, $at): bool {
            if ($connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id = ? AND member_id = ? AND invited_at IS NULL', $this->collaborators), [$list, $member]) < 1) {
                return false;
            }

            $this->touch($connection, $list, $at);

            return true;
        });
    }

    #[Override]
    public function delete(string $list): void
    {
        $this->connection->transactional(function (Connection $connection) use ($list): void {
            // The list first, as an addition locks it: both then wait for each other in the same order.
            $this->lockList($connection, $list);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id = ?', $this->entries), [$list]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id = ?', $this->collaborators), [$list]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE id = ?', $this->lists), [$list]);
        });
    }

    #[Override]
    public function listsOf(string $owner): array
    {
        return $this->listsWhere('l.owner_id = ?', [$owner]);
    }

    #[Override]
    public function listsWithCollaborator(string $member): array
    {
        return $this->listsWhere(\sprintf('l.id IN (SELECT w.list_id FROM %s w WHERE w.member_id = ? AND w.invited_at IS NULL)', $this->collaborators), [$member]);
    }

    #[Override]
    public function listsWithInvitation(string $member): array
    {
        return $this->listsWhere(\sprintf('l.id IN (SELECT w.list_id FROM %s w WHERE w.member_id = ? AND w.invited_at IS NOT NULL)', $this->collaborators), [$member]);
    }

    #[Override]
    public function listsContaining(ItemRef $item): array
    {
        return $this->listsWhere(\sprintf('l.id IN (SELECT e.list_id FROM %s e WHERE e.item_type = ? AND e.item_id = ?)', $this->entries), [$item->type, $item->id]);
    }

    #[Override]
    public function addEntry(Entry $entry, int $maxEntries): void
    {
        $this->connection->transactional(function (Connection $connection) use ($entry, $maxEntries): void {
            if (!$this->lockList($connection, $entry->list)) {
                throw ListNotFound::for($entry->list);
            }

            if ($this->findEntryOfItem($entry->list, $entry->item) instanceof Entry) {
                throw InvalidCuratedList::because('The item is on this list already.');
            }

            if ($this->count($connection, $this->entries, 'list_id', $entry->list) >= $maxEntries) {
                throw ListLimitReached::entries($entry->list, $maxEntries);
            }

            $connection->insert($this->entries, [
                'id' => $entry->id,
                'list_id' => $entry->list,
                'item_type' => $entry->item->type,
                'item_id' => $entry->item->id,
                'note' => $entry->note,
                'note_by' => $entry->noteBy,
                'added_by' => $entry->addedBy,
                'added_at' => $entry->addedAt,
                'updated_at' => $entry->updatedAt,
                'position' => $this->lastPosition($connection, $this->entries, $entry->list) + 1,
            ], ['added_at' => Types::DATETIME_UTC_IMMUTABLE, 'updated_at' => Types::DATETIME_UTC_IMMUTABLE]);
        });
    }

    #[Override]
    public function saveEntry(Entry $entry): void
    {
        $this->connection->update(
            $this->entries,
            ['note' => $entry->note, 'note_by' => $entry->noteBy, 'updated_at' => $entry->updatedAt],
            ['list_id' => $entry->list, 'id' => $entry->id],
            ['updated_at' => Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function removeEntry(string $list, string $entry): void
    {
        $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id = ? AND id = ?', $this->entries), [$list, $entry]);
    }

    #[Override]
    public function findEntry(string $list, string $entry): ?Entry
    {
        return $this->entriesWhere('list_id = ? AND id = ?', [$list, $entry])[0] ?? null;
    }

    #[Override]
    public function findEntryOfItem(string $list, ItemRef $item): ?Entry
    {
        return $this->entriesWhere('list_id = ? AND item_type = ? AND item_id = ?', [$list, $item->type, $item->id])[0] ?? null;
    }

    #[Override]
    public function entriesOf(string $list): array
    {
        return $this->entriesWhere('list_id = ?', [$list]);
    }

    #[Override]
    public function countEntries(string $list): int
    {
        return $this->count($this->connection, $this->entries, 'list_id', $list);
    }

    #[Override]
    public function reorder(string $list, array $entries): void
    {
        $this->connection->transactional(function (Connection $connection) use ($list, $entries): void {
            $this->lockList($connection, $list);
            $current = $this->strings($connection->fetchFirstColumn(\sprintf('SELECT id FROM %s WHERE list_id = ? ORDER BY position', $this->entries), [$list]));
            // The entries named first, then any added meanwhile; one removed meanwhile matches no row.
            $order = [...$entries, ...array_diff($current, $entries)];

            foreach ($order as $position => $entry) {
                $connection->update($this->entries, ['position' => $position], ['list_id' => $list, 'id' => $entry]);
            }
        });
    }

    #[Override]
    public function entriesAddedBy(string $member): array
    {
        return $this->entriesWhere('added_by = ?', [$member]);
    }

    #[Override]
    public function forget(string $member): void
    {
        $this->connection->transactional(function (Connection $connection) use ($member): void {
            foreach ([$this->entries, $this->collaborators] as $table) {
                $connection->executeStatement(\sprintf('DELETE FROM %s WHERE list_id IN (SELECT id FROM %s WHERE owner_id = ?)', $table, $this->lists), [$member]);
            }

            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE owner_id = ?', $this->lists), [$member]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE member_id = ?', $this->collaborators), [$member]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE added_by = ?', $this->entries), [$member]);
            $connection->update($this->entries, ['note' => '', 'note_by' => null], ['note_by' => $member]);
            $connection->executeStatement(\sprintf('DELETE FROM %s WHERE owner_id = ?', $this->owners), [$member]);
        });
    }

    #[Override]
    public function forgetItem(ItemRef $item): void
    {
        $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE item_type = ? AND item_id = ?', $this->entries), [$item->type, $item->id]);
    }

    /**
     * The lists a condition on `l` selects, in the order they were made, each with its collaborators and its invited members, in
     * two reads.
     *
     * @param list<string> $parameters
     *
     * @return list<CuratedList>
     */
    private function listsWhere(string $condition, array $parameters): array
    {
        $collaborators = [];
        $invited = [];

        foreach ($this->connection->fetchAllNumeric(
            \sprintf('SELECT c.list_id, c.member_id, c.invited_at FROM %s c WHERE c.list_id IN (SELECT l.id FROM %s l WHERE %s) ORDER BY c.position', $this->collaborators, $this->lists, $condition),
            $parameters,
        ) as [$list, $member, $invitedAt]) {
            if (null === $invitedAt) {
                $collaborators[$this->string($list)][] = $this->string($member);
            } else {
                $invited[$this->string($list)][] = $this->string($member);
            }
        }

        return array_map(
            fn (array $row): CuratedList => $this->list($row, $collaborators, $invited),
            $this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s l WHERE %s ORDER BY l.created_at, l.id', self::LIST_COLUMNS, $this->lists, $condition), $parameters),
        );
    }

    /**
     * The entries a condition selects, in their order on their list.
     *
     * @param list<string> $parameters
     *
     * @return list<Entry>
     */
    private function entriesWhere(string $condition, array $parameters): array
    {
        return array_map(
            fn (array $row): Entry => new Entry(
                $this->string($row['id']),
                $this->string($row['list_id']),
                new ItemRef($this->string($row['item_type']), $this->string($row['item_id'])),
                $this->string($row['note']),
                $this->string($row['added_by']),
                $this->instant($row['added_at']),
                $this->instant($row['updated_at']),
                null === $row['note_by'] ? null : $this->string($row['note_by']),
            ),
            $this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s WHERE %s ORDER BY position', self::ENTRY_COLUMNS, $this->entries, $condition), $parameters),
        );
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

    private function lastPosition(Connection $connection, string $table, string $list): int
    {
        return $this->number($connection->fetchOne(\sprintf('SELECT COALESCE(MAX(position), 0) FROM %s WHERE list_id = ?', $table), [$list]));
    }

    private function touch(Connection $connection, string $list, DateTimeImmutable $at): void
    {
        $connection->update($this->lists, ['updated_at' => $at], ['id' => $list], ['updated_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    /**
     * @param array<string, mixed>        $row
     * @param array<string, list<string>> $collaborators by list
     * @param array<string, list<string>> $invited       by list
     */
    private function list(array $row, array $collaborators, array $invited): CuratedList
    {
        $id = $this->string($row['id']);
        $access = Access::tryFrom($this->string($row['access'])) ?? throw new UnexpectedValueException('The access of a stored list is unknown.');
        $ranked = true === $this->connection->convertToPHPValue($row['ranked'], Types::BOOLEAN);

        return new CuratedList(
            $id,
            $this->string($row['owner_id']),
            new ListDefinition($this->string($row['title']), $this->string($row['description']), $access, $ranked),
            $collaborators[$id] ?? [],
            $this->instant($row['created_at']),
            $this->instant($row['updated_at']),
            $invited[$id] ?? [],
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
        return \is_int($value) || \is_string($value) && 1 === preg_match('/^\d+$/D', $value) ? (int) $value : throw new UnexpectedValueException('A count of a stored list is not a whole number.');
    }

    private function listsTable(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->lists)
            ->setColumns(
                $this->ulidColumn('id'),
                $this->memberColumn('owner_id'),
                $this->textColumn('title', ListDefinition::MAX_TITLE_LENGTH),
                $this->textColumn('description', ListDefinition::MAX_DESCRIPTION_LENGTH),
                $this->textColumn('access', 16),
                Column::editor()->setUnquotedName('ranked')->setTypeName(Types::BOOLEAN)->create(),
                $this->instantColumn('created_at'),
                $this->instantColumn('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(Index::editor()->setUnquotedName($this->lists.'_by_owner')->setUnquotedColumnNames('owner_id', 'created_at')->create())
            ->create();
    }

    private function collaboratorsTable(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->collaborators)
            ->setColumns(
                $this->ulidColumn('list_id'),
                $this->memberColumn('member_id'),
                Column::editor()->setUnquotedName('position')->setTypeName(Types::INTEGER)->create(),
                $this->invitedAtColumn(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('list_id', 'member_id')->create())
            ->setIndexes(Index::editor()->setUnquotedName($this->collaborators.'_by_member')->setUnquotedColumnNames('member_id')->create())
            ->create();
    }

    private function entriesTable(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->entries)
            ->setColumns(
                $this->ulidColumn('id'),
                $this->ulidColumn('list_id'),
                $this->identifierColumn('item_type', 32, 'ascii'),
                $this->identifierColumn('item_id', ItemRef::MAX_ID_LENGTH, 'utf8mb4'),
                $this->textColumn('note', Entry::MAX_NOTE_LENGTH),
                $this->memberColumn('added_by'),
                $this->instantColumn('added_at'),
                $this->instantColumn('updated_at'),
                Column::editor()->setUnquotedName('position')->setTypeName(Types::INTEGER)->create(),
                $this->noteByColumn(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName($this->entries.'_by_list_item')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('list_id', 'item_type', 'item_id')->create(),
                Index::editor()->setUnquotedName($this->entries.'_by_position')->setUnquotedColumnNames('list_id', 'position')->create(),
                Index::editor()->setUnquotedName($this->entries.'_by_item')->setUnquotedColumnNames('item_type', 'item_id')->create(),
                Index::editor()->setUnquotedName($this->entries.'_by_adder')->setUnquotedColumnNames('added_by')->create(),
            )
            ->create();
    }

    /**
     * Last and nullable, as version 0.2 adds it to a table that holds rows.
     */
    private function noteByColumn(): Column
    {
        return $this->memberColumn('note_by')->edit()->setNotNull(false)->create();
    }

    /**
     * When a member who has not answered was invited; null for a collaborator, as in the rows written before version 0.3.
     */
    private function invitedAtColumn(): Column
    {
        return $this->instantColumn('invited_at')->edit()->setNotNull(false)->create();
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
     * @param non-empty-string $name
     */
    private function ulidColumn(string $name): Column
    {
        return $this->identifierColumn($name, 26, 'ascii');
    }

    /**
     * A member's identifier: printable UTF-8, compared byte for byte, MySQL's default collation being blind to case.
     *
     * @param non-empty-string $name
     */
    private function memberColumn(string $name): Column
    {
        return $this->identifierColumn($name, Identifier::MAX_MEMBER_LENGTH, 'utf8mb4');
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $charset
     */
    private function identifierColumn(string $name, int $length, string $charset): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length);

        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $column->setCharset($charset)->setCollation($charset.'_bin');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     */
    private function textColumn(string $name, int $length): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private function instantColumn(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->create();
    }
}
