<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Driver\PDO\SQLite\Driver;
use Doctrine\DBAL\Schema\Schema;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;

/**
 * An SQLite database in memory holding the four tables under a prefix.
 */
final class MatchmakingDatabase
{
    private function __construct()
    {
    }

    public static function connect(string $prefix = MatchmakingTables::DEFAULT_PREFIX): InsertCountingConnection
    {
        $connection = new InsertCountingConnection(['memory' => true], new Driver());

        foreach (MatchmakingTables::configure(Schema::editor()->create(), $prefix)->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }
}
