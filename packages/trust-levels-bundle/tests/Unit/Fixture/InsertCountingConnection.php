<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;

/**
 * A connection that counts the rows it is asked to insert, to tell a save that updates from a save that inserts.
 */
final class InsertCountingConnection extends Connection
{
    public int $inserts = 0;

    #[Override]
    public function insert($table, array $data, array $types = []): int|string
    {
        ++$this->inserts;

        return parent::insert($table, $data, $types);
    }
}
