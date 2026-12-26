<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Fund;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;

/**
 * The width of a goal's bar, in hundredths of a percent: logarithmic below 30 % of the target, so that the first gifts
 * show, and linear from there, so that the bar tells the truth where the goal is in sight. Both parts meet at 30 %.
 */
final class ProgressBar
{
    /** The full bar: 100 %, in hundredths of a percent. */
    public const int FULL = 10_000;

    /** Where the bar turns linear, in hundredths of a percent. */
    public const int LINEAR_FROM = 3_000;

    private function __construct()
    {
    }

    /**
     * The width for `$value` raised towards `$target`, in minor units: 0 for nothing, at least 1 for any gift, `FULL`
     * once the target is reached.
     *
     * @throws DonationRefused when the target is not from 1 to `Fund::MAX_AMOUNT`
     */
    public static function width(int $value, int $target): int
    {
        if ($target < 1 || $target > Fund::MAX_AMOUNT) {
            throw DonationRefused::because(\sprintf('A bar fills towards a target from 1 to %d; %d is not.', Fund::MAX_AMOUNT, $target));
        }

        if ($value <= 0) {
            return 0;
        }

        // Capped at the target, which stays under Fund::MAX_AMOUNT, the product fits an integer.
        $reached = min($value, $target);
        $linear = intdiv($reached * self::FULL, $target);

        // 3000 × log10(1 + 30 × ratio) meets the linear width at nothing and at 30 %, lies above it between and below it
        // past: the larger of the two is the logarithmic bar first, the linear one from 30 %.
        return max(1, $linear, (int) floor(self::LINEAR_FROM * log10(1 + 30 * $reached / $target)));
    }
}
