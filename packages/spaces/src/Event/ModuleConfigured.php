<?php

declare(strict_types=1);

namespace Phil\Spaces\Event;

/**
 * Dispatched after a space changed settings of a module and the state was saved, with the names of the settings that
 * changed, never their values.
 */
final readonly class ModuleConfigured
{
    /**
     * @param list<string> $settings
     */
    public function __construct(
        public string $spaceKind,
        public string $spaceId,
        public string $module,
        public array $settings,
    ) {
    }
}
