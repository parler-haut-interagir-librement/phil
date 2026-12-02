<?php

declare(strict_types=1);

namespace Phil\Spaces\Event;

/**
 * Dispatched after a space enabled a module and the state was saved; it carries identifiers only.
 */
final readonly class ModuleEnabled
{
    public function __construct(
        public string $spaceKind,
        public string $spaceId,
        public string $module,
    ) {
    }
}
