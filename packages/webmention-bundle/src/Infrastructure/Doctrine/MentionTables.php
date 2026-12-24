<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The bundle's table: one row by mention, the mention kept in JSON, beside the columns its searches read — the SHA-256
 * of its pair and of its target, which an address of 2048 characters could not index on every database, its status,
 * whether it is due (1, or 0, compared as a number on every database), when it was received, and, while it is due, how
 * many verifications were started and when the last one was: a later pass leaves alone one still under way.
 *
 * On MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that they compare byte by byte,
 * as PostgreSQL and SQLite compare them.
 */
final class MentionTables
{
    public const string MENTIONS = 'phil_webmention_mentions';

    private function __construct()
    {
    }

    /**
     * Adds the table the schema lacks.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        if ($schema->hasTable(self::MENTIONS)) {
            return $schema;
        }

        $binary = $platform instanceof AbstractMySQLPlatform;
        $text = static function (string $name, int $length) use ($binary): Column {
            $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length);

            if ($binary) {
                $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
            }

            return $column->create();
        };

        return $schema->edit()->addTable(Table::editor()
            ->setUnquotedName(self::MENTIONS)
            ->setColumns(
                $text('id', 32),
                $text('pair_hash', 64),
                $text('target_hash', 64),
                $text('status', 16),
                Column::editor()->setUnquotedName('due')->setTypeName(Types::SMALLINT)->create(),
                Column::editor()->setUnquotedName('received_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('attempts')->setTypeName(Types::SMALLINT)->setDefaultValue(0)->create(),
                Column::editor()->setUnquotedName('attempted_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('mention')->setTypeName(Types::TEXT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_phil_webmention_pair')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('pair_hash')->create(),
                Index::editor()->setUnquotedName('idx_phil_webmention_target')->setUnquotedColumnNames('target_hash', 'status')->create(),
                Index::editor()->setUnquotedName('idx_phil_webmention_due')->setUnquotedColumnNames('due', 'received_at')->create(),
                Index::editor()->setUnquotedName('idx_phil_webmention_status')->setUnquotedColumnNames('status', 'received_at')->create(),
            )
            ->create())->create();
    }
}
