<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\Exception;

use DomainException;
use Phil\Ddd\Exception\DomainError;

/**
 * The order is not the one the buyer reviewed: a line, a price, the address, the delivery or the total changed since.
 * Nothing is placed, and the review is shown again.
 */
final class ReviewOutdated extends DomainException implements DomainError
{
    public static function create(): self
    {
        return new self('The order changed since it was reviewed.');
    }
}
