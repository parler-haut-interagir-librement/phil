<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;

/**
 * The table of the bundle, `<prefix>kit`: one row per kit, its key, whether it is published, and the whole kit in
 * JSON.
 *
 * **Keys compare byte by byte.** On MySQL and MariaDB, the key is stored in `utf8mb4` with the `utf8mb4_bin`
 * collation; PostgreSQL's default collations are deterministic and SQLite compares bytes.
 */
final class PressKitTables
{
    public const string DEFAULT_PREFIX = 'phil_press_kit_';

    public const string PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/D';

    public const int KEY_LENGTH = 64;

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     */
    public static function kits(string $prefix = self::DEFAULT_PREFIX): string
    {
        if (1 !== preg_match(self::PREFIX_PATTERN, $prefix)) {
            throw new InvalidArgumentException(\sprintf('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; "%s" is not.', $prefix));
        }

        return $prefix.'kit';
    }

    /**
     * Adds the table to the schema, when it is not there yet.
     */
    public static function configure(Schema $schema, string $prefix = self::DEFAULT_PREFIX, ?AbstractPlatform $platform = null): Schema
    {
        $kits = self::kits($prefix);

        if ($schema->hasTable($kits)) {
            return $schema;
        }

        $key = Column::editor()->setUnquotedName('kit_key')->setTypeName(Types::STRING)->setLength(self::KEY_LENGTH);

        if ($platform instanceof AbstractMySQLPlatform) {
            $key->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $schema->edit()->addTable(Table::editor()
            ->setUnquotedName($kits)
            ->setColumns(
                $key->create(),
                Column::editor()->setUnquotedName('published')->setTypeName(Types::BOOLEAN)->create(),
                Column::editor()->setUnquotedName('document')->setTypeName(Types::TEXT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('kit_key')->create())
            ->create())->create();
    }
}
