<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Exception;

use DomainException;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\Ddd\Exception\DomainError;

/**
 * A change an order in its state no longer allows: lines and adjustments change only in a cart, draws are recorded
 * only on a placed order, a cart with issues left is neither quoted nor placed, a tax exemption needs the billing
 * address it is given for, a frozen order is not made a cart again, and a state moves only along its transitions.
 */
final class OrderLocked extends DomainException implements DomainError
{
    public static function notACart(string $number, OrderState $state): self
    {
        return new self(\sprintf('The order %s is %s: its lines and adjustments no longer change.', $number, $state->value));
    }

    public static function notPlaced(string $number, OrderState $state): self
    {
        return new self(\sprintf('The order %s is %s: its draws are made once it is placed and paid.', $number, $state->value));
    }

    public static function transition(string $number, OrderState $from, OrderState $to): self
    {
        return new self(\sprintf('The order %s is %s: it cannot become %s.', $number, $from->value, $to->value));
    }

    public static function frozen(string $number): self
    {
        return new self(\sprintf('The order %s is frozen: neither its lines nor its total change until it is released.', $number));
    }

    public static function noBillingAddress(string $number): self
    {
        return new self(\sprintf('The order %s has no billing address: a tax exemption is given for the address the buyer bills to.', $number));
    }

    public static function empty(string $number): self
    {
        return new self(\sprintf('The order %s has no line: an empty cart cannot be placed.', $number));
    }

    /**
     * @param list<CartIssue> $issues
     */
    public static function issues(string $number, array $issues): self
    {
        $kinds = array_unique(array_map(static fn (CartIssue $issue): string => $issue->kind->value, $issues));

        return new self(\sprintf('The order %s has %d issue(s) left — %s —: resolve them before it is quoted or placed.', $number, \count($issues), implode(', ', $kinds)));
    }

    public static function status(string $number, OrderState $state, string $status, OrderState $attachedTo): self
    {
        return new self(\sprintf('The order %s is %s: the status "%s" belongs to %s orders.', $number, $state->value, $status, $attachedTo->value));
    }

    public static function forcingRefused(string $number, OrderState $from, OrderState $to): self
    {
        return new self(\sprintf('The order %s is %s: nobody here may force it to %s.', $number, $from->value, $to->value));
    }

    public static function blocked(string $number, OrderState $state, string $transition): self
    {
        return new self(\sprintf('The order %s is %s: the transition "%s" is not open to it.', $number, $state->value, $transition));
    }
}
