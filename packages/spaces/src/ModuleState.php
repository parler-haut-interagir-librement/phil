<?php

declare(strict_types=1);

namespace Phil\Spaces;

/**
 * What a space keeps of one module: whether it is enabled, and the settings the space chose. A module disabled keeps
 * its settings, and its content stays where its bundle keeps it, ready for the day it is enabled again.
 */
final readonly class ModuleState
{
    /**
     * @param array<string, bool|int|string> $settings the values the space set, by setting name; the others take
     *                                                 their default
     */
    public function __construct(
        public bool $enabled,
        public array $settings = [],
    ) {
    }

    public function withEnabled(bool $enabled): self
    {
        return new self($enabled, $this->settings);
    }

    /**
     * @param array<string, bool|int|string> $settings
     */
    public function withSettings(array $settings): self
    {
        return new self($this->enabled, $settings);
    }
}
