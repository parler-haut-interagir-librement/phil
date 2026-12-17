<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Fixture;

use Override;
use Phil\ShareLinks\Contract\SharingPolicy;
use Phil\ShareLinks\SharedResource;

/**
 * Sharing allowed everywhere but in the resources a test turns it off for.
 */
final class SwitchablePolicy implements SharingPolicy
{
    /** @var list<string> */
    public array $off = [];

    #[Override]
    public function allowsSharing(SharedResource $resource): bool
    {
        return !\in_array($resource->type.'/'.$resource->id, $this->off, true);
    }
}
