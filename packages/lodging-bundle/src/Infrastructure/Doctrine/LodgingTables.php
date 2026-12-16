<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Phil\LodgingBundle\Domain\Identifier;

/**
 * The three tables of the bundle, under a prefix: `<prefix>event`, the events open to lodging and their end date;
 * `<prefix>stay`, one row per guest and event, needs as their codes, roommates and preferred rooms in JSON;
 * `<prefix>bed`, the bed given to a guest for an event. Dates are kept as dates, without an hour.
 *
 * **Identifiers compare byte by byte.** On MySQL and MariaDB they are stored in `utf8mb4` with the `utf8mb4_bin`
 * collation, where a server's default would read `Guest-7` as `guest-7`. PostgreSQL's default collations are
 * deterministic and SQLite compares bytes: their columns keep the default.
 */
final class LodgingTables
{
    public const string DEFAULT_PREFIX = 'phil_lodging_';

    public const string PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/D';

    /** Every need code, joined by commas, fits. */
    public const int NEEDS_LENGTH = 255;

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     */
    public static function events(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'event';
    }

    /**
     * @return non-empty-string
     */
    public static function stays(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'stay';
    }

    /**
     * @return non-empty-string
     */
    public static function beds(string $prefix = self::DEFAULT_PREFIX): string
    {
        return self::checked($prefix).'bed';
    }

    /**
     * Adds the three tables to the schema, each when it is not there yet.
     */
    public static function configure(Schema $schema, string $prefix = self::DEFAULT_PREFIX, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $events = self::events($prefix);
        $stays = self::stays($prefix);
        $beds = self::beds($prefix);

        if (!$schema->hasTable($events)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($events)
                ->setColumns(self::identifier('id', $binary), self::date('ends_on'))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->create())->create();
        }

        if (!$schema->hasTable($stays)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($stays)
                ->setColumns(
                    self::identifier('event', $binary),
                    self::identifier('guest', $binary),
                    self::date('arrival'),
                    self::date('departure'),
                    Column::editor()->setUnquotedName('needs')->setTypeName(Types::STRING)->setLength(self::NEEDS_LENGTH)->create(),
                    Column::editor()->setUnquotedName('roommates')->setTypeName(Types::TEXT)->create(),
                    Column::editor()->setUnquotedName('preferences')->setTypeName(Types::TEXT)->create(),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('event', 'guest')->create())
                ->setIndexes(Index::editor()->setUnquotedName($stays.'_guest')->setUnquotedColumnNames('guest')->create())
                ->create())->create();
        }

        if (!$schema->hasTable($beds)) {
            $schema = $schema->edit()->addTable(Table::editor()
                ->setUnquotedName($beds)
                ->setColumns(
                    self::identifier('event', $binary),
                    self::identifier('guest', $binary),
                    self::identifier('room', $binary),
                    self::identifier('bed', $binary),
                    self::date('arrival'),
                    self::date('departure'),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('event', 'guest')->create())
                ->setIndexes(Index::editor()->setUnquotedName($beds.'_guest')->setUnquotedColumnNames('guest')->create())
                ->create())->create();
        }

        return $schema;
    }

    private static function checked(string $prefix): string
    {
        if (1 !== preg_match(self::PREFIX_PATTERN, $prefix)) {
            throw new InvalidArgumentException('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".');
        }

        return $prefix;
    }

    /**
     * @param non-empty-string $name
     */
    private static function identifier(string $name, bool $binary): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(Identifier::MAX_LENGTH);

        if ($binary) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function date(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATE_IMMUTABLE)->create();
    }
}
