<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;

/**
 * A connection that counts the rows it is asked to insert, to tell a save that updates from a save that inserts, and
 * that may skip its next updates and answer as MySQL does for a row that already holds the values: no row changed.
 */
final class InsertCountingConnection extends Connection
{
    public int $inserts = 0;

    public int $unchangedUpdates = 0;

    #[Override]
    public function insert($table, array $data, array $types = []): int|string
    {
        ++$this->inserts;

        return parent::insert($table, $data, $types);
    }

    #[Override]
    public function update($table, array $data, array $criteria = [], array $types = []): int|string
    {
        if ($this->unchangedUpdates > 0) {
            --$this->unchangedUpdates;

            return 0;
        }

        return parent::update($table, $data, $criteria, $types);
    }
}
