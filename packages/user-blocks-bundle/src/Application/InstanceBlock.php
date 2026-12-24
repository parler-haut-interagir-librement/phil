<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application;

use DateTimeImmutable;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocksBundle\Application\Exception\InstanceBlockRefused;

/**
 * A measure the instance takes for every member on a group or a domain, a federated server that floods the site for
 * instance, until the administrators remove it. Each member may lift it for themselves.
 */
final readonly class InstanceBlock
{
    public function __construct(
        public Target $target,
        public RestrictionLevel $level,
        public DateTimeImmutable $since,
    ) {
        if (TargetKind::Member === $target->kind) {
            throw InstanceBlockRefused::because('The instance mutes or ignores a group or a domain; a member is left to moderation.');
        }

        if (RestrictionLevel::Block === $level) {
            throw InstanceBlockRefused::because('The instance mutes or ignores; only a member blocks another member.');
        }
    }
}
