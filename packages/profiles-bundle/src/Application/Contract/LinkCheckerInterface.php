<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application\Contract;

use Phil\Url\Url;

/**
 * Checks that the page a profile links to links back to the profile's page, by a `rel="me"` link.
 */
interface LinkCheckerInterface
{
    /**
     * Whether the page links back to the target; false when the page cannot be read: unreachable, not HTML, refused.
     */
    public function linksBack(Url $page, Url $target): bool;
}
