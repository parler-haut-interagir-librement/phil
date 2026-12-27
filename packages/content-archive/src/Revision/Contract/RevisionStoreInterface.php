<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision\Contract;

use Phil\ContentArchive\Revision\RevisionHistory;
use Phil\ContentTransfer\ItemRef;

/**
 * Where the application keeps the revisions of its contents.
 */
interface RevisionStoreInterface
{
    public function history(ItemRef $ref): RevisionHistory;

    /**
     * Removes the revisions, all or none, in one transaction. One that became current, public or named since the history
     * was read must stay, and stops the removal.
     *
     * @param non-empty-list<string> $ids
     */
    public function remove(ItemRef $ref, array $ids): void;
}
