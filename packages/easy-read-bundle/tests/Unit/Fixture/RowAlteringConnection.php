<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;

/**
 * A connection that changes one column of the rows it reads, to give the store a value SQLite would not keep, such as
 * an integer in a text column.
 */
final class RowAlteringConnection extends Connection
{
    public ?string $column = null;

    public mixed $value = null;

    #[Override]
    public function fetchAllAssociative(string $query, array $params = [], array $types = []): array
    {
        $rows = parent::fetchAllAssociative($query, $params, $types);

        if (null === $this->column) {
            return $rows;
        }

        return array_map(fn (array $row): array => \array_key_exists($this->column, $row) ? [$this->column => $this->value] + $row : $row, $rows);
    }
}
