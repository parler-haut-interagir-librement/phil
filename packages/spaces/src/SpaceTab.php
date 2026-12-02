<?php

declare(strict_types=1);

namespace Phil\Spaces;

/**
 * A tab shown on the page of a space: the module it belongs to, the route it opens and its label.
 */
final readonly class SpaceTab
{
    public function __construct(
        public string $module,
        public string $route,
        public string $label,
    ) {
    }
}
