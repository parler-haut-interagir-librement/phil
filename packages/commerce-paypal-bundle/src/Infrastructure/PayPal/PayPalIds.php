<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

use InvalidArgumentException;

/**
 * The ids PayPal gives its orders, captures, authorizations, refunds, events and webhooks: letters, digits and `-`.
 * Only such an id is put in a path of the API or a notification, so that nothing read from a request or an answer
 * reaches another path.
 */
final readonly class PayPalIds
{
    /** Orders and captures have 17 characters, events about 40; the bound leaves room without letting a body through. */
    private const string SHAPE = '/^[A-Za-z0-9-]{1,64}$/D';

    private function __construct()
    {
    }

    public static function is(string $value): bool
    {
        return 1 === preg_match(self::SHAPE, $value);
    }

    /**
     * @throws InvalidArgumentException when the value is not a PayPal id
     */
    public static function check(string $value): string
    {
        if (!self::is($value)) {
            throw new InvalidArgumentException('A PayPal id is 1 to 64 letters, digits or "-".');
        }

        return $value;
    }
}
