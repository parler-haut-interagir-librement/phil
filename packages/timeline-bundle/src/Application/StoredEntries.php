<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Override;
use Phil\TimelineBundle\Domain\Contract\EntrySourceInterface;
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;

/**
 * The source of the entries written by hand, kept by the bundle's store, under the name `entered`.
 */
final readonly class StoredEntries implements EntrySourceInterface
{
    public const string NAME = 'entered';

    public function __construct(private EntryStoreInterface $store)
    {
    }

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function entries(string $timeline, int $limit): iterable
    {
        return $this->store->entries($timeline, $limit);
    }
}
