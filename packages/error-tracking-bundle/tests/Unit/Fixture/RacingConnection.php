<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;

/**
 * A connection on which another worker inserts the same group, with a title of its own, right after the store looked for
 * it; it counts the inserts and the savepoints asked of it.
 */
final class RacingConnection extends Connection
{
    public bool $racing = true;

    public int $inserts = 0;

    public int $savepoints = 0;

    #[Override]
    public function createSavepoint(string $savepoint): void
    {
        ++$this->savepoints;
        parent::createSavepoint($savepoint);
    }

    #[Override]
    public function fetchOne(string $query, array $params = [], array $types = []): mixed
    {
        $found = parent::fetchOne($query, $params, $types);

        if ($this->racing && str_starts_with($query, 'SELECT 1 ')) {
            $this->racing = false;
            parent::insert('phil_error_group', ['fingerprint' => $params[0], 'title' => 'Raced', 'status' => 'open', 'times_seen' => 99, 'first_seen_at' => '2026-11-01 08:00:00', 'last_seen_at' => '2026-11-01 08:00:00']);
        }

        return $found;
    }

    #[Override]
    public function insert(string $table, array $data, array $types = []): int|string
    {
        ++$this->inserts;

        return parent::insert($table, $data, $types);
    }
}
