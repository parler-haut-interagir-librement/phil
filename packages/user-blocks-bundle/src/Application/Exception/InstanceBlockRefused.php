<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application\Exception;

use InvalidArgumentException;

/**
 * A measure of the instance the bundle does not take: one on a member, which is moderation's to decide, or a block,
 * which only a member holds on another member.
 */
final class InstanceBlockRefused extends InvalidArgumentException implements UserBlocksBundleExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
