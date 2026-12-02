<?php

declare(strict_types=1);

namespace Phil\Spaces\Event;

/**
 * Dispatched after a space disabled a module and the state was saved; the module's content is kept.
 */
final readonly class ModuleDisabled
{
    public function __construct(
        public string $spaceKind,
        public string $spaceId,
        public string $module,
    ) {
    }
}
