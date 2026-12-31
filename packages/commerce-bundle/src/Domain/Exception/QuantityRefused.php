<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Exception;

use DomainException;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * More units of a sellable than one order may hold.
 */
final class QuantityRefused extends DomainException implements QuantityRefusal
{
    /**
     * @param list<string> $messages
     */
    public function __construct(string $message, public readonly SellableReference $reference, public readonly int $maximum, public readonly array $messages = [])
    {
        parent::__construct($message);
    }

    public static function above(SellableReference $reference, int $maximum, int $units): self
    {
        return new self(\sprintf('An order holds %d of the sellable %s at most; %d is refused.', $maximum, $reference->value(), $units), $reference, $maximum);
    }
}
