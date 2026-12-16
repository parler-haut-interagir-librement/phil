<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use Override;
use Phil\ShareLinks\Contract\SharingPolicy;

/**
 * The policy of an application that never turns sharing off.
 */
final class SharingAllowed implements SharingPolicy
{
    #[Override]
    public function allowsSharing(SharedResource $resource): bool
    {
        return true;
    }
}
