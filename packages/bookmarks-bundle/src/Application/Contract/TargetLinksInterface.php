<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Contract;

use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * Between the addresses of a bookmark file and the targets of the application: the lesson, the thread or the page an
 * address leads to, and the address of a target. Called once per bookmark of a file: an implementation holds no state
 * between calls.
 */
interface TargetLinksInterface
{
    /** The target the address leads to; null when the application has none for it. */
    public function targetOf(string $url): ?Target;

    /** The absolute address of the target; null when it has none, and the export leaves it out. */
    public function urlOf(Target $target): ?string;
}
