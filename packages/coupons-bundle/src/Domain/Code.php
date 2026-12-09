<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use Override;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Stringable;

/**
 * A promo code as it is kept and compared: 4 to 32 uppercase letters and digits. What a person types is read
 * leniently — lowercase, spaces and hyphens are accepted and dropped — so that a code read aloud, printed in groups or
 * copied from an email finds the same coupon.
 */
final readonly class Code implements Stringable
{
    private function __construct(
        public string $value,
    ) {
    }

    /**
     * Reads a code as a person typed it, or refuses it.
     */
    public static function of(string $input): self
    {
        return self::tryFrom($input) ?? throw InvalidCoupon::because(\sprintf('"%s" is not a promo code: 4 to 32 letters and digits, spaces and hyphens aside.', mb_scrub(mb_substr($input, 0, 64))));
    }

    /**
     * Reads a code as a person typed it: `null` when it cannot be one.
     */
    public static function tryFrom(string $input): ?self
    {
        $value = strtoupper(str_replace([' ', '-', "\t"], '', $input));

        return 1 === preg_match('/^[A-Z0-9]{4,32}$/D', $value) ? new self($value) : null;
    }

    /**
     * The code in groups of `$size` characters joined by hyphens, easier to read aloud and to copy: `ABCD-EFGH`.
     *
     * @param positive-int $size
     */
    public function grouped(int $size = 4): string
    {
        return implode('-', str_split($this->value, $size));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    #[Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
