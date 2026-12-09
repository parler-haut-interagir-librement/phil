<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Double;

use Override;
use Phil\FeedImport\State\SourceState;
use Phil\FeedImport\State\SourceStateStore;

/**
 * The states of the sources, kept in memory for a test.
 */
final class InMemorySourceStateStore implements SourceStateStore
{
    /** @var array<string, SourceState> */
    public array $states = [];

    public int $saves = 0;

    #[Override]
    public function load(string $sourceId): ?SourceState
    {
        return $this->states[$sourceId] ?? null;
    }

    #[Override]
    public function save(SourceState $state): void
    {
        $this->states[$state->sourceId] = $state;
        ++$this->saves;
    }
}
