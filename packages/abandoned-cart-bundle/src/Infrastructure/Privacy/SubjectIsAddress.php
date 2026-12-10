<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Privacy;

use Override;
use Phil\AbandonedCartBundle\Application\Port\SubjectAddresses;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;

/**
 * The default: the identifier of the request is the address itself, as phil/privacy-bundle names a person who wrote
 * without an account. An application whose accounts have other identifiers gives its own `SubjectAddresses`.
 */
final readonly class SubjectIsAddress implements SubjectAddresses
{
    #[Override]
    public function addressesOf(string $subject): array
    {
        try {
            return [EmailAddress::fromString($subject)];
        } catch (InvalidAbandonedCart) {
            return [];
        }
    }
}
