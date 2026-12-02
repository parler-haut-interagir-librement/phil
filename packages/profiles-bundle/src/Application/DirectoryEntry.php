<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application;

/**
 * A profile in the directory: its member, its name, and its pronouns when they are shown to the viewer.
 */
final readonly class DirectoryEntry
{
    public function __construct(
        public string $member,
        public string $displayName,
        public ?string $pronouns,
    ) {
    }
}
