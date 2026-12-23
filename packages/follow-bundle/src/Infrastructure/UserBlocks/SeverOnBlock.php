<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Infrastructure\UserBlocks;

use Phil\FollowBundle\Application\Follows;
use Phil\FollowBundle\Application\Mutuals;
use Phil\FollowBundle\Domain\Exception\InvalidFollow;
use Phil\FollowBundle\Domain\Identifier;
use Phil\UserBlocks\Event\RestrictionAdded;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\TargetKind;

/**
 * Ends what joined two members once one blocks the other: their follows of each other, their mutual relationship and
 * the requests between them that still wait. Lifting the block brings nothing back.
 */
final readonly class SeverOnBlock
{
    public function __construct(
        private Follows $follows,
        private Mutuals $mutuals,
        private string $memberType = 'member',
    ) {
    }

    public function __invoke(RestrictionAdded $event): void
    {
        if (TargetKind::Member !== $event->kind || RestrictionLevel::Block !== $event->level) {
            return;
        }

        try {
            $blocker = Identifier::subject($this->memberType, $event->owner);
            $blocked = Identifier::subject($this->memberType, $event->target);
        } catch (InvalidFollow) {
            // user-blocks takes identifiers no follow can hold: nothing joins such members, and their block must stand.
            return;
        }

        $this->follows->unfollow($blocker->id, $blocked);
        $this->follows->unfollow($blocked->id, $blocker);

        if ($this->mutuals->enabled()) {
            $this->mutuals->end($blocker->id, $blocked->id);
        }
    }
}
