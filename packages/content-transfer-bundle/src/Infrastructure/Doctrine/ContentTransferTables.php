<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\ContentTransfer\Identifier;
use Phil\ContentTransfer\PackageJson;

/**
 * The two tables of the bundle: the identity map, one row per item of a source site that the target site holds, and
 * the receipts, one row per package received, with its document until it is imported.
 *
 * On MySQL and MariaDB the identifiers are stored in a binary collation that does not pad, `utf8mb4_0900_bin` (MySQL
 * 8.0.17 or later) or `utf8mb4_nopad_bin` (MariaDB), so that they compare byte by byte, as PostgreSQL and SQLite compare
 * them: two items that differ by case, accent or trailing spaces stay two items. `utf8mb4_bin` pads: `42` and `42 `
 * were one item. The document's column is sized for the largest package, which MySQL stores as `LONGTEXT`; its
 * `max_allowed_packet` must let it in.
 */
final class ContentTransferTables
{
    public const string IDENTITIES = 'phil_content_transfer_identities';

    public const string RECEIPTS = 'phil_content_transfer_receipts';

    private const int SITE = 100;

    private const int KIND = 32;

    private function __construct()
    {
    }

    /**
     * Adds the tables the schema lacks.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $binary = match (true) {
            $platform instanceof MariaDBPlatform => 'utf8mb4_nopad_bin',
            $platform instanceof AbstractMySQLPlatform => 'utf8mb4_0900_bin',
            default => null,
        };
        $editor = $schema->edit();

        if (!$schema->hasTable(self::IDENTITIES)) {
            $editor->addTable(self::identities($binary));
        }

        if (!$schema->hasTable(self::RECEIPTS)) {
            $editor->addTable(self::receipts($binary));
        }

        return $editor->create();
    }

    /**
     * @param ?non-empty-string $binary
     */
    private static function identities(?string $binary): Table
    {
        return Table::editor()
            ->setUnquotedName(self::IDENTITIES)
            ->setColumns(
                self::string('origin', self::SITE, $binary),
                self::string('kind', self::KIND, $binary),
                self::string('source_id', Identifier::MAX_ID_LENGTH, $binary),
                self::string('target_id', Identifier::MAX_ID_LENGTH, $binary),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('origin', 'kind', 'source_id')->create())
            ->setIndexes(self::index(self::IDENTITIES, 'target', ['kind', 'target_id']))
            ->create();
    }

    /**
     * @param ?non-empty-string $binary
     */
    private static function receipts(?string $binary): Table
    {
        return Table::editor()
            ->setUnquotedName(self::RECEIPTS)
            ->setColumns(
                self::string('id', 26, $binary),
                self::string('origin', self::SITE, $binary),
                self::string('source', self::SITE, $binary, true),
                self::string('sha256', 64, $binary),
                self::instant('exported_at'),
                self::instant('received_at'),
                Column::editor()->setUnquotedName('items')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('allow_localhost')->setTypeName(Types::BOOLEAN)->create(),
                self::instant('imported_at', true),
                Column::editor()->setUnquotedName('report')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('package')->setTypeName(Types::TEXT)->setLength(PackageJson::MAX_BYTES)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(self::index(self::RECEIPTS, 'origin', ['origin', 'received_at']))
            ->create();
    }

    /**
     * @param non-empty-string                 $table
     * @param non-empty-string                 $suffix
     * @param non-empty-list<non-empty-string> $columns
     */
    private static function index(string $table, string $suffix, array $columns): Index
    {
        return Index::editor()
            ->setUnquotedName($table.'_'.$suffix)
            ->setType(IndexType::REGULAR)
            ->setUnquotedColumnNames(...$columns)
            ->create();
    }

    /**
     * @param non-empty-string  $name
     * @param ?non-empty-string $binary the collation of MySQL or MariaDB; null on the platforms that compare exactly
     */
    private static function string(string $name, int $length, ?string $binary, bool $nullable = false): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

        if (null !== $binary) {
            $column->setCharset('utf8mb4')->setCollation($binary);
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
