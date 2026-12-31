<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Support;

use Override;
use Phil\Availability\Contract\FeedStateStore;
use Phil\Availability\Holidays\FeedState;

/**
 * States kept as an application keeps them: as JSON, read back at each load.
 */
final class ArrayFeedStates implements FeedStateStore
{
    /** @var array<string, string> */
    public array $kept = [];

    #[Override]
    public function load(string $feedId): ?FeedState
    {
        if (!isset($this->kept[$feedId])) {
            return null;
        }

        $data = json_decode($this->kept[$feedId], true, 512, \JSON_THROW_ON_ERROR);

        return FeedState::fromArray(\is_array($data) ? $data : []);
    }

    #[Override]
    public function save(FeedState $state): void
    {
        $this->kept[$state->feedId] = json_encode($state->toArray(), \JSON_THROW_ON_ERROR);
    }
}
