<?php

declare(strict_types=1);

namespace Phil\ReferencesBundle\Application;

use Phil\ReferencesBundle\Domain\Enum\ReferenceStrength;
use Phil\Resource\ResourceReference;

/**
 * A link a collector found in a source: where, to what, and whether it needs its target.
 */
final readonly class Link
{
    public function __construct(
        public string $field,
        public ResourceReference $target,
        public ReferenceStrength $strength = ReferenceStrength::Strong,
    ) {
    }
}
