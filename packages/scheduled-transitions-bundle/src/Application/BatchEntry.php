<?php

declare(strict_types=1);

namespace Phil\ScheduledTransitionsBundle\Application;

use Phil\Resource\ResourceReference;

/**
 * One transition of a batch: `publish` this page.
 */
final readonly class BatchEntry
{
    private function __construct(
        public ResourceReference $resource,
        public string $transition,
    ) {
    }

    public static function of(ResourceReference $resource, string $transition): self
    {
        return new self($resource, $transition);
    }
}
