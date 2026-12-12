<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Exception;

use DomainException;
use Phil\DddBundle\Domain\Exception\DomainError;

/**
 * A delivery method the order's channel does not offer.
 */
final class MethodNotOffered extends DomainException implements DomainError
{
    public static function delivery(string $method, ?string $channel): self
    {
        return new self(\sprintf('The delivery method "%s" is not offered through %s.', $method, $channel ?? 'an order without a channel'));
    }
}
