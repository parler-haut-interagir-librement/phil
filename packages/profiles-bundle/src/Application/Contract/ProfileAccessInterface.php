<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application\Contract;

use Phil\ProfilesBundle\Domain\ValueObject\Viewer;

/**
 * Whether a member's profile is kept from a viewer beyond its audience: a member who blocked the viewer, say. A profile
 * kept so reads as no profile at all; its member and the moderators always see it.
 */
interface ProfileAccessInterface
{
    public function hides(string $owner, Viewer $viewer): bool;
}
