<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Exception;

use DomainException;
use Phil\Ddd\Exception\DomainError;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;

/**
 * A level, a membership or a use of it that cannot be as asked.
 */
final class MembershipRefused extends DomainException implements DomainError
{
    public static function invalidLevel(string $code, string $why): self
    {
        return new self(\sprintf('The membership level "%s" is invalid: %s.', $code, $why));
    }

    public static function invalidTerm(string $why): self
    {
        return new self(\sprintf('The term of a membership is invalid: %s.', $why));
    }

    public static function unknownLevel(string $code): self
    {
        return new self(\sprintf('No membership level is known as "%s".', $code));
    }

    public static function unknown(string $id): self
    {
        return new self(\sprintf('No membership is known as "%s".', $id));
    }

    public static function invalidMember(): self
    {
        return new self('A member is named by a stable identifier of 1 to 255 characters.');
    }

    public static function invalidSource(): self
    {
        return new self("The reference of a membership's source is 1 to 255 characters, and only a manual grant has none.");
    }

    /**
     * @param string $what what the reference names: `use`, `beneficiary`
     */
    public static function referenceTooLong(string $what): self
    {
        return new self(\sprintf('The %s of a membership is named by at most 255 characters of valid UTF-8.', $what));
    }

    public static function endBeforeStart(): self
    {
        return new self('A membership ends after it starts.');
    }

    public static function status(string $id, MembershipStatus $status, string $what): self
    {
        return new self(\sprintf('The membership %s is %s: it cannot %s.', $id, $status->value, $what));
    }

    public static function drivenBySource(string $id): self
    {
        return new self(\sprintf('The membership %s follows its subscription: it renews and ends with it.', $id));
    }

    public static function lifetime(string $id): self
    {
        return new self(\sprintf('The membership %s never ends: there is nothing to renew.', $id));
    }

    public static function noAttachedMembers(string $level): self
    {
        return new self(\sprintf('The level "%s" attaches no other member to a membership.', $level));
    }

    public static function attachedMembersFull(string $id, int $limit): self
    {
        return new self(\sprintf('The membership %s already attaches its %d members.', $id, $limit));
    }

    public static function alreadyAttached(string $id): self
    {
        return new self(\sprintf('The member is already attached to the membership %s, or holds it.', $id));
    }

    public static function usesExhausted(string $id, int $uses): self
    {
        return new self(\sprintf('The membership %s has served its %d uses.', $id, $uses));
    }

    public static function notTransferable(string $level): self
    {
        return new self(\sprintf('A membership of the level "%s" serves its holder and attached members only.', $level));
    }

    public static function usedInParallel(string $id): self
    {
        return new self(\sprintf('The membership %s already serves another use over the same time.', $id));
    }

    public static function usageTaken(string $id, string $usage): self
    {
        return new self(\sprintf('The membership %s already serves the use "%s".', $id, $usage));
    }
}
