<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use LogicException;
use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;

/**
 * The default accounts: a signed-in user is the customer named by their user identifier, and no customer record is
 * made at checkout, so that the box asking for one is not shown.
 */
final readonly class UserIdentifierAccounts implements CustomerAccounts
{
    #[Override]
    public function customerOf(string $userIdentifier): ?string
    {
        return '' === $userIdentifier ? null : $userIdentifier;
    }

    #[Override]
    public function registers(): bool
    {
        return false;
    }

    #[Override]
    public function register(EmailAddress $email, ShippingAddress $address): string
    {
        throw new LogicException('These accounts make no customer record: implement CustomerAccounts to offer one at checkout.');
    }
}
