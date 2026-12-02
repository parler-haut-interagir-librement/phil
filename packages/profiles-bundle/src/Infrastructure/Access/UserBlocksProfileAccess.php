<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Access;

use Override;
use Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;

/**
 * Keeps a member's profile from the members they block with phil/user-blocks. A mute or an ignore keeps nothing: they
 * act on what the holder sees, not on what the target sees. A visitor who is not signed in is blocked by nobody;
 * a block that has ended keeps nothing.
 */
final readonly class UserBlocksProfileAccess implements ProfileAccessInterface
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    #[Override]
    public function hides(string $owner, Viewer $viewer): bool
    {
        if (null === $viewer->member) {
            return false;
        }

        $restriction = $this->userBlocks->restrictionOn($owner, Target::member($viewer->member));

        return $restriction instanceof Restriction && RestrictionLevel::Block === $restriction->level;
    }
}
