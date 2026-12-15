<?php

declare(strict_types=1);

namespace Phil\ResourcePermissions\Tests\Fixtures;

use Doctrine\DBAL\Connection;
use Phil\ResourcePermissions\Dbal\DbalTupleStore;

/**
 * The tuple table on SQLite under `NOCASE`, as a table left under a collation that folds case on MySQL or MariaDB
 * reads: `doc:A` is found for `doc:a`, and the tenant `Main`'s rows for `main`.
 */
final class FoldingTupleTable
{
    public static function create(Connection $connection): void
    {
        $connection->executeStatement('DROP TABLE IF EXISTS '.DbalTupleStore::TABLE);
        $connection->executeStatement(\sprintf(
            "CREATE TABLE %s (scope VARCHAR(128) COLLATE NOCASE DEFAULT '' NOT NULL, object_kind VARCHAR(64) NOT NULL, object_id VARCHAR(255) COLLATE NOCASE NOT NULL, relation VARCHAR(64) NOT NULL, subject_kind VARCHAR(64) NOT NULL, subject_id VARCHAR(255) COLLATE NOCASE NOT NULL, subject_relation VARCHAR(64) NOT NULL, expires_at BIGINT DEFAULT NULL, PRIMARY KEY (scope, object_kind, object_id, relation, subject_kind, subject_id, subject_relation))",
            DbalTupleStore::TABLE,
        ));
    }
}
