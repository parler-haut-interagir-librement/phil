<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain\Exception;

use DomainException;
use Phil\CouponsBundle\Domain\Refusal;
use Phil\Ddd\Exception\DomainError;

/**
 * A code that cannot be redeemed for this purchase, with the reason to tell the customer.
 */
final class CouponRefused extends DomainException implements CouponsException, DomainError
{
    public function __construct(
        public readonly Refusal $refusal,
        string $code,
    ) {
        parent::__construct(\sprintf('The code %s is refused: %s.', $code, $refusal->value));
    }

    public static function because(Refusal $refusal, string $code): self
    {
        return new self($refusal, $code);
    }
}
