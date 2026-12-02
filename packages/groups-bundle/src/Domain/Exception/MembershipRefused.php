<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Exception;

use DomainException;

/**
 * The membership cannot change that way: the person is already a member, the group joins on invitation only, nothing
 * waits to be approved, or no membership exists.
 */
final class MembershipRefused extends DomainException implements GroupsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
