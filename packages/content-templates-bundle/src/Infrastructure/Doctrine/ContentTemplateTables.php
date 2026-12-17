<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The bundle's two tables: the templates, their bodies, fields, guiding questions and variables written as JSON, found
 * by purpose and scope; and the default template of each purpose and scope.
 *
 * On MySQL and MariaDB the short text columns are stored with the `utf8mb4_bin` collation, so that identifiers and keys
 * compare byte by byte, as PostgreSQL and SQLite compare them.
 */
final class ContentTemplateTables
{
    public const string TEMPLATES = 'phil_content_templates';

    public const string DEFAULTS = 'phil_content_template_defaults';

    private function __construct()
    {
    }

    /**
     * Adds the tables the schema lacks, for the application's migrations.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $text = static function (string $name, int $length, bool $nullable = false) use ($binary): Column {
            $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

            if ($binary) {
                $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
            }

            return $column->create();
        };
        $json = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->create();
        $editor = $schema->edit();

        if (!$schema->hasTable(self::TEMPLATES)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::TEMPLATES)
                ->setColumns(
                    $text('id', 128),
                    $text('purpose', 32),
                    // `*`, or the type, `:` and the identifier of a container: 64, 1 and 255 bytes.
                    $text('scope_key', 320),
                    $text('scope_type', 64, true),
                    $text('scope_id', 255, true),
                    Column::editor()->setUnquotedName('label')->setTypeName(Types::STRING)->setLength(200)->create(),
                    $text('format', 16),
                    $json('description'),
                    $json('bodies'),
                    $json('fields'),
                    $json('guides'),
                    $json('variables'),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(Index::editor()->setUnquotedName('idx_phil_content_template_scope')->setUnquotedColumnNames('purpose', 'scope_key')->create())
                ->create());
        }

        if (!$schema->hasTable(self::DEFAULTS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::DEFAULTS)
                ->setColumns($text('purpose', 32), $text('scope_key', 320), $text('template_id', 128))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('purpose', 'scope_key')->create())
                ->setIndexes(Index::editor()->setUnquotedName('idx_phil_content_template_default')->setUnquotedColumnNames('template_id')->create())
                ->create());
        }

        return $editor->create();
    }
}
