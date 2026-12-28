<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;
use Phil\CoursesBundle\Infrastructure\Doctrine\CourseTables;

/**
 * A connection on which another request writes a state document of the same key just before each insertion.
 */
final class RacingConnection extends Connection
{
    #[Override]
    public function insert(string $table, array $data, array $types = []): int|string
    {
        if (CourseTables::STATE === $table) {
            parent::insert($table, ['document' => '{"page":1}', 'updated_at' => '2026-11-12 08:00:00'] + $data);
        }

        return parent::insert($table, $data, $types);
    }
}
