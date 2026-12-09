<?php

declare(strict_types=1);

namespace Phil\UserLists\Exception;

use RuntimeException;

/**
 * The application's membership policy refused a member on the owner's lists. The message names no reason: a refusal
 * never tells which measure, block or setting lies behind it.
 */
final class MemberRefused extends RuntimeException implements UserListsExceptionInterface
{
    public static function for(string $member): self
    {
        return new self(\sprintf('The member "%s" cannot be put on this list.', $member));
    }
}
