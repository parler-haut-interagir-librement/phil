<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Phil\Stockroom\Identifier;
use Phil\Stockroom\Text;

/**
 * The nine tables of the rentals, their names made of one prefix, and their definitions.
 *
 * Identifiers, references and states compare byte by byte, as PHP sorts them for the locks: `utf8mb4_bin` on MySQL and
 * MariaDB, `C` on PostgreSQL; SQLite compares bytes already. Moments are microseconds since the Unix epoch, the span of
 * a rental is in seconds, amounts are in minor units.
 */
final readonly class RentalTables
{
    public const string DEFAULT_PREFIX = 'phil_equipment_rental_';

    /** The shape of a prefix: 1 to 40 lowercase letters, digits or `_`, not starting with a digit. */
    public const string PREFIX_PATTERN = '/^[a-z_][a-z0-9_]{0,39}$/D';

    /** @var non-empty-string */
    public string $equipment;

    /** @var non-empty-string */
    public string $items;

    /** @var non-empty-string */
    public string $kits;

    /** @var non-empty-string */
    public string $parts;

    /** @var non-empty-string */
    public string $accessories;

    /** @var non-empty-string */
    public string $rentals;

    /** @var non-empty-string */
    public string $lines;

    /** @var non-empty-string */
    public string $handed;

    /** @var non-empty-string */
    public string $returned;

    /**
     * @throws InvalidArgumentException when the prefix does not have its shape
     */
    public function __construct(
        public string $prefix = self::DEFAULT_PREFIX,
    ) {
        if (1 !== preg_match(self::PREFIX_PATTERN, $prefix)) {
            throw new InvalidArgumentException(\sprintf('"%s" is not a prefix of table names: 1 to 40 lowercase letters, digits or "_", not starting with a digit.', mb_strimwidth($prefix, 0, 60, '…')));
        }

        $this->equipment = $prefix.'equipment';
        $this->items = $prefix.'equipment_item';
        $this->kits = $prefix.'kit';
        $this->parts = $prefix.'kit_part';
        $this->accessories = $prefix.'accessory';
        $this->rentals = $prefix.'rental';
        $this->lines = $prefix.'rental_line';
        $this->handed = $prefix.'handed_piece';
        $this->returned = $prefix.'returned_piece';
    }

    /**
     * The names of the nine tables, in the order they are created.
     *
     * @return list<non-empty-string>
     */
    public function names(): array
    {
        return [$this->equipment, $this->items, $this->kits, $this->parts, $this->accessories, $this->rentals, $this->lines, $this->handed, $this->returned];
    }

    /**
     * Adds the tables a schema lacks: the one the ORM generates, or one a migration builds.
     */
    public function configureSchema(Schema $schema, AbstractPlatform $platform): Schema
    {
        $editor = $schema->edit();

        foreach ($this->definitions($platform) as $table) {
            if (!$schema->hasTable($table->getObjectName()->toString())) {
                $editor->addTable($table);
            }
        }

        return $editor->create();
    }

    /**
     * @return list<Table>
     */
    public function definitions(AbstractPlatform $platform): array
    {
        return [
            $this->table($this->equipment, ['id'], [], [
                $this->key($platform, 'id'),
                $this->text('name', Text::NAME),
                $this->integer('preparation_minutes'),
                $this->integer('turnaround_minutes'),
                $this->integer('set_aside'),
                $this->currency($platform),
                ...$this->terms(),
            ]),
            $this->table($this->items, ['equipment', 'position'], [$this->index($this->items.'_item', ['item'], IndexType::UNIQUE)], [
                $this->key($platform, 'equipment'),
                $this->integer('position'),
                $this->key($platform, 'item'),
            ]),
            $this->table($this->kits, ['id'], [], [
                $this->key($platform, 'id'),
                $this->text('name', Text::NAME),
            ]),
            $this->table($this->parts, ['kit', 'position'], [], [
                $this->key($platform, 'kit'),
                $this->integer('position'),
                $this->key($platform, 'equipment'),
                $this->integer('quantity'),
            ]),
            $this->table($this->accessories, ['resource', 'position'], [], [
                $this->key($platform, 'resource'),
                $this->integer('position'),
                $this->key($platform, 'equipment'),
                $this->integer('quantity'),
                $this->flag('required'),
            ]),
            $this->table($this->rentals, ['id'], [
                $this->index($this->rentals.'_start', ['status', 'starts_at']),
                $this->index($this->rentals.'_end', ['status', 'ends_at']),
                $this->index($this->rentals.'_hold', ['status', 'hold_expires_at']),
                $this->index($this->rentals.'_settled', ['is_settled', 'closed_at']),
                $this->index($this->rentals.'_reference', ['reference', 'created_at']),
                $this->index($this->rentals.'_holder', ['holder', 'starts_at']),
                $this->index($this->rentals.'_forget', ['forget_holder', 'is_settled']),
            ], [
                $this->key($platform, 'id'),
                $this->key($platform, 'holder'),
                $this->big('starts_at'),
                $this->big('ends_at'),
                $this->key($platform, 'status', length: 16),
                $this->big('created_at'),
                $this->big('hold_expires_at', true),
                $this->key($platform, 'reference', true),
                $this->key($platform, 'deposit_reference', true, 255),
                $this->big('handed_over_at', true),
                $this->big('closed_at', true),
                $this->currency($platform),
                $this->big('settled_deposit', true),
                $this->big('settled_late_fee', true),
                $this->big('settled_damages', true),
                $this->flag('settled_collected', true),
                $this->flag('is_settled'),
                $this->flag('forget_holder'),
            ]),
            $this->table($this->lines, ['rental', 'position'], [$this->index($this->lines.'_occupied', ['equipment', 'occupies_until', 'occupies_from'])], [
                $this->key($platform, 'rental'),
                $this->integer('position'),
                $this->key($platform, 'equipment'),
                $this->integer('quantity'),
                ...$this->terms(),
                $this->big('occupies_from', true),
                $this->big('occupies_until', true),
            ]),
            $this->table($this->handed, ['rental', 'position'], [], $this->pieces($platform)),
            $this->table($this->returned, ['rental', 'position'], [], [
                ...$this->pieces($platform),
                $this->key($platform, 'item_condition', length: 16),
                $this->big('returned_at'),
            ]),
        ];
    }

    /**
     * @param non-empty-string                 $name
     * @param non-empty-list<non-empty-string> $primaryKey
     * @param list<Index>                      $indexes
     * @param list<Column>                     $columns
     */
    private function table(string $name, array $primaryKey, array $indexes, array $columns): Table
    {
        return Table::editor()
            ->setUnquotedName($name)
            ->setColumns(...$columns)
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...$primaryKey)->create())
            ->setIndexes(...$indexes)
            ->create();
    }

    /**
     * An index, even a unique one, rather than a constraint: Doctrine reads a constraint back as an index, and every
     * diff would then drop it.
     *
     * @param non-empty-string                 $name
     * @param non-empty-list<non-empty-string> $columns
     */
    private function index(string $name, array $columns, IndexType $type = IndexType::REGULAR): Index
    {
        return Index::editor()->setUnquotedName($name)->setUnquotedColumnNames(...$columns)->setType($type)->create();
    }

    /**
     * What an equipment, or a line of a rental, asks for one piece.
     *
     * @return list<Column>
     */
    private function terms(): array
    {
        return [
            $this->big('deposit', true),
            $this->big('late_amount', true),
            $this->integer('late_every', true),
            $this->integer('late_grace', true),
            $this->big('late_maximum', true),
        ];
    }

    /**
     * @return list<Column>
     */
    private function pieces(AbstractPlatform $platform): array
    {
        return [
            $this->key($platform, 'rental'),
            $this->integer('position'),
            $this->key($platform, 'equipment'),
            $this->key($platform, 'item'),
            $this->integer('quantity'),
            $this->text('note', Text::NOTE, true),
            Column::editor()->setUnquotedName('photos')->setTypeName(Types::JSON)->create(),
        ];
    }

    private function currency(AbstractPlatform $platform): Column
    {
        return $this->key($platform, 'currency', true, 3);
    }

    /**
     * A column compared byte by byte.
     *
     * @param non-empty-string $name
     * @param positive-int     $length
     */
    private function key(AbstractPlatform $platform, string $name, bool $nullable = false, int $length = Identifier::MAX_LENGTH): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

        if ($platform instanceof AbstractMySQLPlatform) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        } elseif ($platform instanceof PostgreSQLPlatform) {
            $column->setCollation('C');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     * @param positive-int     $length
     */
    private function text(string $name, int $length, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private function integer(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull(!$nullable)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private function big(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::BIGINT)->setNotNull(!$nullable)->create();
    }

    /**
     * Zero or one: a number compares and reads back the same on every database, unlike a boolean.
     *
     * @param non-empty-string $name
     */
    private function flag(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::SMALLINT)->setNotNull(!$nullable)->create();
    }
}
