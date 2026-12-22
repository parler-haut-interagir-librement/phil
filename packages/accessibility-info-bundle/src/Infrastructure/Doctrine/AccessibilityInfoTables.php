<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The tables of the bundle, added to the schema Doctrine generates, so that the migrations of the application create
 * them.
 */
final class AccessibilityInfoTables
{
    public const string INFOS = 'phil_accessibility_info';

    public const string ACCESS_NEEDS = 'phil_accessibility_info_access_need';

    private function __construct()
    {
    }

    public static function configure(Schema $schema): Schema
    {
        $editor = $schema->edit();

        if (!$schema->hasTable(self::INFOS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::INFOS)
                ->addColumn(Column::editor()->setUnquotedName('info_key')->setTypeName(Types::STRING)->setLength(64)->create())
                ->addColumn(Column::editor()->setUnquotedName('document')->setTypeName(Types::TEXT)->create())
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('info_key')->create())
                ->create());
        }

        if (!$schema->hasTable(self::ACCESS_NEEDS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::ACCESS_NEEDS)
                ->addColumn(Column::editor()->setUnquotedName('info_key')->setTypeName(Types::STRING)->setLength(64)->create())
                ->addColumn(Column::editor()->setUnquotedName('participant')->setTypeName(Types::STRING)->setLength(191)->create())
                ->addColumn(Column::editor()->setUnquotedName('sealed')->setTypeName(Types::TEXT)->create())
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('info_key', 'participant')->create())
                ->create());
        }

        return $editor->create();
    }
}
