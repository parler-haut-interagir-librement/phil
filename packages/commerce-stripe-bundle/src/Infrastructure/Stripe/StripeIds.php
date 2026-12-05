<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe;

use InvalidArgumentException;

/**
 * The ids of Stripe's objects — a prefix such as `pi_`, then letters, digits and "_" —, checked before one is put in a path
 * or trusted from a notification.
 */
final readonly class StripeIds
{
    private function __construct()
    {
    }

    public static function is(string $id, string $prefix): bool
    {
        return str_starts_with($id, $prefix) && 1 === preg_match('/^[a-z]{1,10}_[A-Za-z0-9_]{1,240}$/D', $id);
    }

    /**
     * @throws InvalidArgumentException when it is not an id of the prefix
     */
    public static function check(string $id, string $prefix): string
    {
        if (!self::is($id, $prefix)) {
            throw new InvalidArgumentException(\sprintf('A Stripe id starting with "%s", then letters, digits or "_", is expected.', $prefix));
        }

        return $id;
    }
}
