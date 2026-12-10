<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Integration\PageProtection;

use Phil\ContentAccess\Viewer;

/**
 * Who a member of the wiki is to the levels of phil/page-protection: their roles, and the verified domain of their
 * address when a level asks for it. Called for every gesture the policy checks: an implementation holds no state
 * between calls.
 */
interface WikiViewersInterface
{
    /** The viewer of the member, or an anonymous one for a visitor, null. */
    public function viewerOf(?string $member): Viewer;
}
