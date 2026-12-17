<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Policy;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;

/**
 * A distance driven, in tenths of the policy's unit: what an odometer shows, never a float.
 */
final readonly class Distance
{
    /** 99,999.9: farther than a claim of mileage plausibly goes, and far from any overflow of its amount. */
    public const int MAXIMUM_TENTHS = 999_999;

    private function __construct(
        public int $tenths,
    ) {
    }

    public static function ofTenths(int $tenths): self
    {
        if ($tenths < 1 || $tenths > self::MAXIMUM_TENTHS) {
            throw ExpenseRefused::invalid('distance', 'it is 0.1 to 99999.9');
        }

        return new self($tenths);
    }

    /**
     * Reads a distance as a person types it: `12`, `12.5`; one decimal at most, refused rather than rounded.
     */
    public static function read(string $distance): self
    {
        if (1 !== preg_match('/\A(\d{1,5})(?:\.(\d))?\z/', $distance, $parts)) {
            throw ExpenseRefused::invalid('distance', 'it is written with digits and one decimal at most');
        }

        return self::ofTenths((int) ($parts[1].($parts[2] ?? '0')));
    }

    public function toDecimal(): string
    {
        return \sprintf('%d.%d', intdiv($this->tenths, 10), $this->tenths % 10);
    }
}
