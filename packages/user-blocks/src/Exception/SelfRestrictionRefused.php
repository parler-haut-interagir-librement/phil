<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Exception;

use DomainException;

/**
 * A member tried to block, ignore or mute themselves.
 */
final class SelfRestrictionRefused extends DomainException implements UserBlocksExceptionInterface
{
    public static function for(string $member): self
    {
        return new self(\sprintf('The member "%s" cannot block, ignore or mute themselves.', $member));
    }
}
