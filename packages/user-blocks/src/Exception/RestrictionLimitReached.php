<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Exception;

use OverflowException;

/**
 * A member holds as many restrictions, or keyword filters, as the library keeps for one member.
 */
final class RestrictionLimitReached extends OverflowException implements UserBlocksExceptionInterface
{
    public static function restrictions(string $member, int $limit): self
    {
        return new self(\sprintf('The member "%s" holds %d restrictions, the most one member keeps: lift one, or purge the expired ones.', $member, $limit));
    }

    public static function filters(string $member, int $limit): self
    {
        return new self(\sprintf('The member "%s" holds %d keyword filters, the most one member keeps.', $member, $limit));
    }
}
