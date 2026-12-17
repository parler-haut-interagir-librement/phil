<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Fixture;

use Override;
use Phil\ShareLinks\Contract\Hierarchy;
use Phil\ShareLinks\SharedResource;

/**
 * A handbook, `document/handbook`, holding its chapter `document/chapter-1`.
 */
final class Tree implements Hierarchy
{
    #[Override]
    public function ancestorsOf(SharedResource $resource): array
    {
        return $resource->equals(new SharedResource('document', 'chapter-1')) ? [new SharedResource('document', 'handbook')] : [];
    }
}
