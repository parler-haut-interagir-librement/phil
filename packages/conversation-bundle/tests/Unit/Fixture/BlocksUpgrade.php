<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalUserBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;
use RuntimeException;

/**
 * The upgrade from 0.2, as a site runs it: the migration Doctrine writes from the old schema to the new one, with the
 * queries of a document put right before it drops `phil_conversation_block`.
 */
final readonly class BlocksUpgrade
{
    private const string BLOCK = 'phil_conversation_block';

    private Schema $before;

    public function __construct(private Connection $connection)
    {
        $this->before = Schema::editor()->create()->edit()->addTable(Table::editor()
            ->setUnquotedName(self::BLOCK)
            ->setColumns($this->participant('participant'), $this->participant('blocked'))
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('participant', 'blocked')->create())
            ->create())->create();
    }

    /**
     * @param list<array{string, string}> $blocks who blocked whom in 0.2
     */
    public function install(array $blocks): void
    {
        $tables = [self::BLOCK, UserBlocksTables::restrictions(), UserBlocksTables::filters(), UserBlocksTables::instanceBlocks(), UserBlocksTables::instanceLifts()];

        foreach ($tables as $table) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        $this->run($this->before->toSql($this->connection->getDatabasePlatform()));

        foreach ($blocks as [$participant, $blocked]) {
            $this->connection->insert(self::BLOCK, ['participant' => $participant, 'blocked' => $blocked]);
        }
    }

    /**
     * The statements of the migration, the queries of the document in their place.
     *
     * @return list<string>
     */
    public function migration(string $document): array
    {
        $platform = $this->connection->getDatabasePlatform();
        $after = UserBlocksTables::configure(Schema::editor()->create(), platform: $platform);
        $difference = $this->connection->createSchemaManager()->createComparator()->compareSchemas($this->before, $after);
        $statements = [];

        foreach ($platform->getAlterSchemaSQL($difference) as $statement) {
            if ('DROP TABLE '.self::BLOCK === $statement) {
                array_push($statements, ...$this->queries($document));
            }

            $statements[] = $statement;
        }

        return $statements;
    }

    /**
     * @param list<string>     $statements
     * @param Restriction|null $measure    what a member took once the new table exists, before the copy
     */
    public function run(array $statements, ?Restriction $measure = null): void
    {
        foreach ($statements as $statement) {
            if ($measure instanceof Restriction && str_starts_with($statement, 'UPDATE ')) {
                $this->store()->save($measure);
            }

            $this->connection->executeStatement($statement);
        }
    }

    public function store(): DbalUserBlocksStore
    {
        return new DbalUserBlocksStore($this->connection);
    }

    public static function mute(string $owner, string $member): Restriction
    {
        return new Restriction($owner, Target::member($member), RestrictionLevel::Mute, new DateTimeImmutable('2026-11-01 00:00:00 UTC'), new DateTimeImmutable('2026-11-02 00:00:00 UTC'));
    }

    /**
     * @return list<string>
     */
    private function queries(string $document): array
    {
        $platform = $this->connection->getDatabasePlatform();
        $heading = match (true) {
            $platform instanceof AbstractMySQLPlatform => 'MySQL and MariaDB',
            $platform instanceof PostgreSQLPlatform => 'PostgreSQL',
            default => 'SQLite',
        };

        if (1 !== preg_match('/^ *```sql\n *-- '.$heading.'\n(.+?)^ *```$/ms', $document, $block)) {
            throw new RuntimeException('The document gives no query for '.$heading.'.');
        }

        return array_values(array_filter(array_map(trim(...), explode(';', $block[1])), static fn (string $query): bool => '' !== $query));
    }

    /**
     * @param non-empty-string $name
     */
    private function participant(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(190)->create();
    }
}
