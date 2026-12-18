<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Exception;

use DomainException;
use Phil\Ddd\Exception\DomainError;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Domain\ReleaseState;

/**
 * A step the release or the pre-order does not allow where it stands.
 */
final class PreorderRefused extends DomainException implements PreordersException, DomainError
{
    public static function unknownRelease(string $key): self
    {
        return new self(\sprintf('No release "%s" is announced.', $key));
    }

    public static function releaseExists(string $key): self
    {
        return new self(\sprintf('The release "%s" is already announced.', $key));
    }

    public static function release(string $key, ReleaseState $state, string $step): self
    {
        return new self(\sprintf('The release "%s" is %s: it cannot %s.', $key, $state->value, $step));
    }

    public static function locked(string $key): self
    {
        return new self(\sprintf('The release "%s" is locked: its pre-orders are neither taken nor changed any more.', $key));
    }

    public static function notLocked(string $key): self
    {
        return new self(\sprintf('The release "%s" is not locked: there is nothing to reopen.', $key));
    }

    public static function unknownPreorder(string $orderNumber): self
    {
        return new self(\sprintf('The order %s is not a pre-order.', $orderNumber));
    }

    public static function alreadyPreordered(string $orderNumber): self
    {
        return new self(\sprintf('The order %s is already a pre-order: an order waits for one release.', $orderNumber));
    }

    public static function preorder(string $orderNumber, PreorderState $state, string $step): self
    {
        return new self(\sprintf('The pre-order %s is %s: it cannot %s.', $orderNumber, $state->value, $step));
    }

    public static function alreadyNoticed(string $orderNumber): self
    {
        return new self(\sprintf('The buyer of the pre-order %s is already told its release is out.', $orderNumber));
    }

    public static function remindersStopped(string $orderNumber): self
    {
        return new self(\sprintf('The buyer of the pre-order %s stopped its reminders.', $orderNumber));
    }

    public static function notNoticed(string $orderNumber): self
    {
        return new self(\sprintf('The buyer of the pre-order %s is not told its release is out yet: its balance waits.', $orderNumber));
    }
}
