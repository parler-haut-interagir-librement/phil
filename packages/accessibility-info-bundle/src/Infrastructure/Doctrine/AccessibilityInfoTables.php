<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The tables of the bundle, added to the schema Doctrine generates, so that the migrations of the application create
 * them. The keys compare byte by byte: `utf8mb4_bin` on MySQL and MariaDB, whose default collations take the participant
 * `Ann` for `ann`; the default collation elsewhere, which already does.
 */
final class AccessibilityInfoTables
{
    public const string INFOS = 'phil_accessibility_info';

    public const string ACCESS_NEEDS = 'phil_accessibility_info_access_need';

    private function __construct()
    {
    }

    /**
     * Without a platform, the keys keep the default collation: the schema listener always gives the one of its
     * connection.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $editor = $schema->edit();

        if (!$schema->hasTable(self::INFOS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::INFOS)
                ->addColumn(self::key('info_key', 64, $binary))
                ->addColumn(Column::editor()->setUnquotedName('document')->setTypeName(Types::TEXT)->create())
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('info_key')->create())
                ->create());
        }

        if (!$schema->hasTable(self::ACCESS_NEEDS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::ACCESS_NEEDS)
                ->addColumn(self::key('info_key', 64, $binary))
                ->addColumn(self::key('participant', 191, $binary))
                ->addColumn(Column::editor()->setUnquotedName('sealed')->setTypeName(Types::TEXT)->create())
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('info_key', 'participant')->create())
                ->create());
        }

        return $editor->create();
    }

    /**
     * @param non-empty-string $name
     * @param positive-int     $length
     */
    private static function key(string $name, int $length, bool $binary): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length);

        if ($binary) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }
}
