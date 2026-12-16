<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Contract;

use Phil\ShareLinks\SharedResource;

/**
 * The containers above a resource, read when a link covers a subtree or when sharing is turned off for a container.
 */
interface Hierarchy
{
    /**
     * @return list<SharedResource> the parent first, then its parent, up to the root
     */
    public function ancestorsOf(SharedResource $resource): array;
}
