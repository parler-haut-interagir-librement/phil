<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;

/**
 * A connection that changes one column of the rows it reads, to give the store a value SQLite would not keep, such as
 * an integer in a text column, and counts the queries and the rows it reads.
 */
final class RowAlteringConnection extends Connection
{
    public ?string $column = null;

    public mixed $value = null;

    private int $reads = 0;

    private int $rowsRead = 0;

    /**
     * The queries and the rows read since the last call, which starts the count again.
     *
     * @return array{int, int}
     */
    public function readsSinceLastTime(): array
    {
        $reads = [$this->reads, $this->rowsRead];
        $this->reads = 0;
        $this->rowsRead = 0;

        return $reads;
    }

    #[Override]
    public function fetchAllAssociative(string $query, array $params = [], array $types = []): array
    {
        $rows = parent::fetchAllAssociative($query, $params, $types);
        ++$this->reads;
        $this->rowsRead += \count($rows);

        if (null === $this->column) {
            return $rows;
        }

        return array_map(fn (array $row): array => \array_key_exists($this->column, $row) ? [$this->column => $this->value] + $row : $row, $rows);
    }
}
