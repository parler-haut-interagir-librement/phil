<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Fund;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\Money\Money;

/**
 * The share of an amount a part of a whole stands for: what a refund of a part of an order takes off one of its lines.
 */
final class Share
{
    private function __construct()
    {
    }

    /**
     * `$amount` × `$part` ÷ `$whole`, rounded half up to the minor unit. It never falls as the part grows, and the whole
     * gives the amount itself: refunds counted together always add up.
     *
     * @throws DonationRefused when the amount is negative, or not 0 ≤ part ≤ whole with a whole from 1 to `2 ** 61`
     */
    public static function of(Money $amount, int $part, int $whole): Money
    {
        if ($amount->isNegative() || $part < 0 || $part > $whole || $whole < 1 || $whole > 2 ** 61) {
            throw DonationRefused::because(\sprintf('The share %d of %d of an amount cannot be taken.', $part, $whole));
        }

        $quotient = 0;
        $remainder = 0;

        // The product of two amounts may not fit an integer: it is divided bit by bit, the remainder under the whole.
        foreach (str_split(decbin($amount->minorUnits)) as $bit) {
            $quotient *= 2;
            $remainder *= 2;

            if ('1' === $bit) {
                $remainder += $part;
            }

            $quotient += intdiv($remainder, $whole);
            $remainder %= $whole;
        }

        return Money::of($quotient + ($remainder * 2 >= $whole ? 1 : 0), $amount->currency);
    }
}
