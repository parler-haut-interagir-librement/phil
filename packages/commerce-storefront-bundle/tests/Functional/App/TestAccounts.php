<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional\App;

use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;

/**
 * Customers named `customer-<user>`, and records made on request, counted.
 */
final class TestAccounts implements CustomerAccounts
{
    /** @var list<string> */
    public static array $registered = [];

    #[Override]
    public function customerOf(string $userIdentifier): string
    {
        return 'customer-'.$userIdentifier;
    }

    #[Override]
    public function registers(): bool
    {
        return true;
    }

    #[Override]
    public function register(EmailAddress $email, ShippingAddress $address): string
    {
        self::$registered[] = $email->value;

        return 'customer-new-'.\count(self::$registered);
    }
}
