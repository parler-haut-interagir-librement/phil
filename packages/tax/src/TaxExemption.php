<?php

declare(strict_types=1);

namespace Phil\Tax;

use DateTimeImmutable;
use Phil\Tax\Exception\InvalidExemption;
use Phil\Tax\Exception\InvalidTaxRate;

/**
 * An exemption the seller verified on a proof — a reseller's GST and QST registration numbers, an exemption
 * certificate —: the taxes it lifts, by their codes, for the number it was verified against, from a date until another.
 *
 * It holds for that number only: a buyer who enters another number has no exemption until the new one is verified.
 * Which proofs are accepted, and how they are verified, is the application's decision; the library only drops the
 * exempted rates.
 */
final readonly class TaxExemption
{
    /**
     * @param non-empty-list<string> $codes
     */
    private function __construct(
        public string $number,
        public array $codes,
        public DateTimeImmutable $verifiedAt,
        public DateTimeImmutable $validFrom,
        public ?DateTimeImmutable $validUntil,
    ) {
    }

    /**
     * @param string                 $number     the number on the proof, kept without its spaces, in uppercase
     * @param list<string>           $codes      the codes of the rates lifted, `GST` and `QST` for instance
     * @param DateTimeImmutable|null $validUntil the first instant it no longer holds; null when the proof has no end
     */
    public static function verified(string $number, array $codes, DateTimeImmutable $verifiedAt, DateTimeImmutable $validFrom, ?DateTimeImmutable $validUntil = null): self
    {
        $normalized = self::normalize($number);

        if (1 !== preg_match('/^[A-Z0-9-]{1,64}$/D', $normalized)) {
            throw InvalidExemption::number($number);
        }

        if ([] === $codes) {
            throw InvalidExemption::noCode();
        }

        foreach ($codes as $code) {
            if (1 !== preg_match('/^[A-Z][A-Z0-9_-]{0,31}$/D', $code)) {
                throw InvalidTaxRate::code($code);
            }
        }

        if ($validUntil instanceof DateTimeImmutable && $validUntil <= $validFrom) {
            throw InvalidExemption::period();
        }

        return new self($normalized, array_values(array_unique($codes)), $verifiedAt, $validFrom, $validUntil);
    }

    /**
     * Whether the number the buyer gives now is the one verified, spaces and case aside.
     */
    public function isFor(string $number): bool
    {
        return self::normalize($number) === $this->number;
    }

    public function holdsOn(DateTimeImmutable $at): bool
    {
        return $at >= $this->validFrom && (!$this->validUntil instanceof DateTimeImmutable || $at < $this->validUntil);
    }

    /**
     * The rates still due on a sale made at that instant: every rate when the exemption does not hold then.
     *
     * @param list<TaxRate> $rates
     *
     * @return list<TaxRate>
     */
    public function remaining(array $rates, DateTimeImmutable $at): array
    {
        if (!$this->holdsOn($at)) {
            return $rates;
        }

        return array_values(array_filter($rates, fn (TaxRate $rate): bool => !\in_array($rate->code, $this->codes, true)));
    }

    private static function normalize(string $number): string
    {
        return strtoupper(preg_replace('/\s+/', '', $number) ?? $number);
    }
}
