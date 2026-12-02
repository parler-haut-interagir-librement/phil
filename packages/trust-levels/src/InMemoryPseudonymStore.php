<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use Phil\TrustLevels\Contract\PseudonymStoreInterface;

/**
 * The pseudonyms in memory, for tests and scripts: they last as long as the object.
 */
final class InMemoryPseudonymStore implements PseudonymStoreInterface
{
    /** @var array<string, PseudonymRecord> */
    private array $records = [];

    public function find(string $context, string $handle): ?PseudonymRecord
    {
        return $this->records[$context."\0".$handle] ?? null;
    }

    public function add(PseudonymRecord $record): void
    {
        $this->records[$record->context."\0".$record->handle] ??= $record;
    }
}
