<?php

declare(strict_types=1);

namespace Phil\ReferencesBundle\Tests\Unit\Fixtures;

use Doctrine\ORM\EntityManagerInterface;
use Phil\ReferencesBundle\Infrastructure\Doctrine\Contract\StoredSources;

/**
 * The database's copy of a document, when it differs from the one in memory.
 */
final class StoredCopies implements StoredSources
{
    /** @var array<string, Document|null> by identifier; `null` for a row that is gone */
    public array $copies = [];

    /** @var list<object> */
    public array $read = [];

    public function read(EntityManagerInterface $entityManager, object $source): ?object
    {
        $this->read[] = $source;

        return $source instanceof Document && \array_key_exists($source->id, $this->copies) ? $this->copies[$source->id] : $source;
    }
}
