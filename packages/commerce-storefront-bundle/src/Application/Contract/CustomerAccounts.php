<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;

/**
 * Where the users of Symfony Security meet the customers of the orders: the customer a signed-in user is, and the
 * customer record made when a buyer ticks the box that asks for one. The application implements it;
 * `Application\UserIdentifierAccounts`, the default, takes the user identifier as the customer and makes no record.
 */
interface CustomerAccounts
{
    /**
     * The customer of the signed-in user, or `null` for a user who is none.
     */
    public function customerOf(string $userIdentifier): ?string;

    /**
     * Whether the store makes a customer record when a buyer asks for one at checkout: without it, the box is not shown.
     */
    public function registers(): bool;

    /**
     * Makes the customer record a buyer asked for, and returns its identifier; called only when the buyer ticked the box.
     */
    public function register(EmailAddress $email, ShippingAddress $address): string;
}
