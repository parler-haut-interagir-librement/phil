<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\SecretSantaBundle\Domain\Exchange\Exchange;

/**
 * The tables of the exchanges: `phil_secret_santa_exchange` with its sealed draw, `phil_secret_santa_participant` with
 * each sealed address, and `phil_secret_santa_question`, which names the giver alone so that no column holds a pair.
 * Moments are kept in UTC; the participants and questions go with their exchange.
 *
 * On MySQL and MariaDB, the identifiers are stored in `utf8mb4_bin`, where a server's default would read `Noel` as
 * `noel`; the other platforms already compare byte by byte.
 */
final class SecretSantaTables
{
    public const string EXCHANGE = 'phil_secret_santa_exchange';

    public const string PARTICIPANT = 'phil_secret_santa_participant';

    public const string QUESTION = 'phil_secret_santa_question';

    private function __construct()
    {
    }

    /**
     * A new schema with the tables added, each left as it is when the schema already has it.
     *
     * @param AbstractPlatform|null $platform the platform of the connection the tables are for
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $editor = $schema->edit();

        foreach (self::tables($platform instanceof AbstractMySQLPlatform) as $name => $table) {
            if (!$schema->hasTable($name)) {
                $editor->addTable($table);
            }
        }

        return $editor->create();
    }

    /**
     * @return array<non-empty-string, Table>
     */
    private static function tables(bool $binary): array
    {
        return [
            self::EXCHANGE => Table::editor()->setUnquotedName(self::EXCHANGE)
                ->addColumn(self::identifier('id', $binary))
                ->addColumn(self::identifier('organizer', $binary))
                ->addColumn(self::column('delivery', Types::STRING, true, 16))
                ->addColumn(self::column('addresses_from', Types::DATETIME_UTC_IMMUTABLE, false))
                ->addColumn(self::column('draw', Types::TEXT, false))
                ->setPrimaryKeyConstraint(self::primary('id'))
                ->addIndex(self::index(self::EXCHANGE.'_organizer', IndexType::REGULAR, 'organizer'))
                ->create(),
            self::PARTICIPANT => Table::editor()->setUnquotedName(self::PARTICIPANT)
                ->addColumn(self::identifier('exchange', $binary))
                ->addColumn(self::identifier('participant', $binary))
                ->addColumn(self::column('address', Types::TEXT, false))
                ->setPrimaryKeyConstraint(self::primary('exchange', 'participant'))
                ->addIndex(self::index(self::PARTICIPANT.'_person', IndexType::REGULAR, 'participant'))
                ->addForeignKeyConstraint(self::parent('fk_phil_secret_santa_participant'))
                ->create(),
            self::QUESTION => Table::editor()->setUnquotedName(self::QUESTION)
                ->addColumn(self::identifier('exchange', $binary))
                ->addColumn(self::column('id', Types::STRING, true, 32))
                ->addColumn(self::identifier('giver', $binary))
                ->addColumn(self::column('seq', Types::INTEGER, true))
                ->addColumn(self::column('question', Types::TEXT, true))
                ->addColumn(self::column('answer', Types::TEXT, false))
                ->addColumn(self::column('asked_at', Types::DATETIME_UTC_IMMUTABLE, true))
                ->setPrimaryKeyConstraint(self::primary('exchange', 'id'))
                ->addIndex(self::index(self::QUESTION.'_number', IndexType::UNIQUE, 'exchange', 'giver', 'seq'))
                ->addForeignKeyConstraint(self::parent('fk_phil_secret_santa_question'))
                ->create(),
        ];
    }

    /**
     * @param non-empty-string $name
     */
    private static function column(string $name, string $type, bool $required, ?int $length = null): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName($type)->setLength($length)->setNotNull($required)->create();
    }

    /**
     * An identifier of the application, compared byte by byte.
     *
     * @param non-empty-string $name
     */
    private static function identifier(string $name, bool $binary): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(Exchange::MAX_ID_BYTES);

        if ($binary) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $column
     * @param non-empty-string ...$columns
     */
    private static function index(string $name, IndexType $type, string $column, string ...$columns): Index
    {
        return Index::editor()->setUnquotedName($name)->setType($type)->setUnquotedColumnNames($column, ...$columns)->create();
    }

    /**
     * @param non-empty-string $column
     * @param non-empty-string ...$columns
     */
    private static function primary(string $column, string ...$columns): PrimaryKeyConstraint
    {
        return PrimaryKeyConstraint::editor()->setUnquotedColumnNames($column, ...$columns)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function parent(string $name): ForeignKeyConstraint
    {
        return ForeignKeyConstraint::editor()
            ->setUnquotedName($name)
            ->setUnquotedReferencingColumnNames('exchange')
            ->setUnquotedReferencedTableName(self::EXCHANGE)
            ->setUnquotedReferencedColumnNames('id')
            ->create();
    }
}
