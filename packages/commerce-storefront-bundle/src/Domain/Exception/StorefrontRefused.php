<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\Exception;

use DomainException;
use Phil\DddBundle\Domain\Exception\DomainError;

/**
 * A step of the storefront refused: a value out of bounds, a cart that is no longer one, a link already used. The
 * message names the rule, never what the buyer typed, so that it can be logged.
 */
final class StorefrontRefused extends DomainException implements DomainError
{
    public static function because(string $rule): self
    {
        return new self($rule);
    }
}
