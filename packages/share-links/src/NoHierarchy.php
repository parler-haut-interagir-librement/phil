<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use Override;
use Phil\ShareLinks\Contract\Hierarchy;

/**
 * The hierarchy of an application whose resources have no containers: a link opens its own resource only.
 */
final class NoHierarchy implements Hierarchy
{
    #[Override]
    public function ancestorsOf(SharedResource $resource): array
    {
        return [];
    }
}
