<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\OwnershipTransfer\Identifier;

/**
 * The table of the transfers, pending and ended, one row each, its instants in `datetime_utc_immutable` columns.
 *
 * `pending_resource` holds the key of the resource while the transfer is pending and null once it ended: its unique
 * index keeps one pending offer per resource even when two requests offer it at once, since every platform lets a
 * unique index hold many nulls. On MySQL and MariaDB the identifiers are stored with the `utf8mb4_bin` collation, so that
 * they compare byte by byte, as PostgreSQL and SQLite compare them.
 */
final class OwnershipTransferTables
{
    public const string TRANSFERS = 'phil_ownership_transfers';

    /** The longest key of a resource: a type of 32 characters, the colon, an identifier of 191 bytes. */
    private const int RESOURCE_KEY = 32 + 1 + Identifier::MAX_MEMBER_LENGTH;

    private function __construct()
    {
    }

    /**
     * Adds the table when the schema lacks it.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        if ($schema->hasTable(self::TRANSFERS)) {
            return $schema;
        }

        return $schema->edit()->addTable(self::table($platform instanceof AbstractMySQLPlatform))->create();
    }

    private static function table(bool $binary): Table
    {
        $member = Identifier::MAX_MEMBER_LENGTH;

        return Table::editor()
            ->setUnquotedName(self::TRANSFERS)
            ->setColumns(
                self::string('id', 26, $binary),
                self::string('resource_type', 32, $binary),
                self::string('resource_id', $member, $binary),
                self::string('pending_resource', self::RESOURCE_KEY, $binary, true),
                self::string('from_member', $member, $binary, true),
                self::string('to_member', $member, $binary, true),
                self::string('kept_role', 32, $binary, true),
                self::string('status', 16, $binary),
                self::instant('offered_at'),
                self::instant('expires_at', true),
                self::instant('settled_at', true),
                self::string('settled_by', $member, $binary, true),
                Column::editor()->setUnquotedName('reason')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                self::index('pending', ['pending_resource'], true),
                self::index('resource', ['resource_type', 'resource_id', 'offered_at']),
                self::index('to', ['to_member', 'status']),
                self::index('from', ['from_member', 'status']),
                self::index('expiry', ['status', 'expires_at']),
                self::index('settled_by', ['settled_by']),
            )
            ->create();
    }

    /**
     * @param non-empty-string                 $suffix
     * @param non-empty-list<non-empty-string> $columns
     */
    private static function index(string $suffix, array $columns, bool $unique = false): Index
    {
        return Index::editor()
            ->setUnquotedName(self::TRANSFERS.'_'.$suffix)
            ->setType($unique ? IndexType::UNIQUE : IndexType::REGULAR)
            ->setUnquotedColumnNames(...$columns)
            ->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $binary, bool $nullable = false): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

        if ($binary) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function instant(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->setNotNull(!$nullable)->create();
    }
}
