<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Contract;

use Phil\ContentTransfer\ItemRef;

/**
 * What the target site remembers of the items it received: for a source site and an item of it, the item's identifier
 * on the target site. It is how a second transfer of the same content updates it instead of copying it twice.
 *
 * Kept by the application on the target site, in its database: a unique key on the source site and the item's key.
 */
interface IdentityMapInterface
{
    public function targetOf(string $origin, ItemRef $ref): ?string;

    /**
     * Records the item's identifier on the target site, replacing the one it had.
     */
    public function remember(string $origin, ItemRef $ref, string $targetId): void;

    /**
     * Forgets the item, when the target site deletes it.
     */
    public function forget(string $origin, ItemRef $ref): void;
}
