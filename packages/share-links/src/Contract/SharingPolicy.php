<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Contract;

use Phil\ShareLinks\SharedResource;

/**
 * Whether links may open a resource, asked of the resource and of each container above it: turning sharing off for a
 * collection closes every link inside it, and turning it back on opens them again.
 */
interface SharingPolicy
{
    public function allowsSharing(SharedResource $resource): bool;
}
