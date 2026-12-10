<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application\Contract;

use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Model\Page;

/**
 * Who does what in a wiki. The application answers from its own rules — the members of a course, the staff of a group —
 * and may answer per page. A visitor who is not signed in comes as a null member, and only ever reads.
 *
 * Called on every request: an implementation holds no state between calls, or resets it with `kernel.reset`.
 */
interface WikiPolicyInterface
{
    /**
     * @param Page|null $page the page acted on — when creating one, the page about to be created, not saved yet —; null
     *                        when listing the wiki
     */
    public function allows(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): bool;
}
