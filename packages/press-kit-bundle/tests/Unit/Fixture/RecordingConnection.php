<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;

/**
 * A connection that records the types each INSERT binds its values with.
 */
final class RecordingConnection extends Connection
{
    /** @var list<array<int|string, mixed>> */
    public array $insertTypes = [];

    #[Override]
    public function insert(string $table, array $data, array $types = []): int|string
    {
        $this->insertTypes[] = $types;

        return parent::insert($table, $data, $types);
    }
}
