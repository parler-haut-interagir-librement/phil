<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Fixture;

use Override;
use Phil\ContentArchive\Revision\Contract\RevisionStoreInterface;
use Phil\ContentArchive\Revision\RevisionHistory;
use Phil\ContentTransfer\ItemRef;

final class MemoryRevisionStore implements RevisionStoreInterface
{
    /**
     * @var list<array{string, list<string>}>
     */
    public array $removed = [];

    public function __construct(
        public RevisionHistory $history,
    ) {
    }

    #[Override]
    public function history(ItemRef $ref): RevisionHistory
    {
        return $this->history;
    }

    #[Override]
    public function remove(ItemRef $ref, array $ids): void
    {
        $this->removed[] = [$ref->key(), $ids];
    }
}
