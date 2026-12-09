<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain\Exception;

use DomainException;

/**
 * A paste, a shopping list or an order the bundle refuses as a whole. A refused line never throws: it comes back with
 * its status, and the other lines go through.
 */
final class QuickOrderRefused extends DomainException implements QuickOrderExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function notACart(string $number): self
    {
        return new self(\sprintf('The order %s is no longer a cart: nothing is added to it.', $number));
    }

    /**
     * The same message whether the order is someone else's or not yet placed, so that a guessed number tells nothing.
     */
    public static function notReorderable(string $number): self
    {
        return new self(\sprintf('The order %s is not a past order of this customer.', $number));
    }

    /**
     * The same message whether the list does not exist or belongs to another owner.
     */
    public static function noSuchList(string $id): self
    {
        return new self(\sprintf('No shopping list %s.', $id));
    }

    public static function changedMeanwhile(string $id): self
    {
        return new self(\sprintf('The shopping list %s was changed meanwhile: read it again.', $id));
    }
}
