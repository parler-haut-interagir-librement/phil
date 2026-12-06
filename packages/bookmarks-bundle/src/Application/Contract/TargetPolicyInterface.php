<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Contract;

use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * What the application says of its targets: who may bookmark one, and who may see one in a shared list. The bundle
 * never reads the targets themselves.
 */
interface TargetPolicyInterface
{
    /** Whether the member may bookmark the target: it exists, and the member may read it. */
    public function canBookmark(string $member, Target $target): bool;

    /** Whether the target may be shown to the reader of a shared list; null for a visitor who is not signed in. */
    public function canSee(?string $viewer, Target $target): bool;
}
