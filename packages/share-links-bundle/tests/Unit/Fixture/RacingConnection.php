<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;

/**
 * A connection on which another server inserts its own row into a table just before this one does, once: the race a
 * store must survive.
 */
final class RacingConnection extends Connection
{
    /** @var array<string, array<string, mixed>> by table, the row the other server inserts first */
    private array $first = [];

    /**
     * @param array<string, mixed> $row
     */
    public function insertFirst(string $table, array $row): void
    {
        $this->first[$table] = $row;
    }

    #[Override]
    public function insert(string $table, array $data, array $types = []): int|string
    {
        if (isset($this->first[$table])) {
            parent::insert($table, $this->first[$table]);
            unset($this->first[$table]);
        }

        return parent::insert($table, $data, $types);
    }
}
