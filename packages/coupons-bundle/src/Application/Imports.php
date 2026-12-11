<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Application;

use DateTimeImmutable;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;
use Psr\Clock\ClockInterface;

/**
 * Imports codes chosen elsewhere — printed by a partner, sold by a ticket office — each with its own terms, as the
 * rows of a table read them: every row is checked before any code is added, and one refused row adds none.
 *
 * The columns are `code`, the only one required, then `max_uses`, `customer`, `first_purchase_only`,
 * `once_per_customer`, `starts_at`, `ends_at` and `label`; an empty cell sets no limit. A date carries its offset, as
 * `2026-12-31T23:59:59-05:00` or `2027-01-01T04:59:59Z`; a yes or no is `1` or `0`, `true` or `false`.
 */
final readonly class Imports
{
    public const array COLUMNS = ['code', 'max_uses', 'customer', 'first_purchase_only', 'once_per_customer', 'starts_at', 'ends_at', 'label'];

    // How many refused rows the error names, the others counted.
    private const int NAMED = 20;

    public function __construct(
        private CouponStore $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The coupons the rows give, checked, none added.
     *
     * @param iterable<int, array<string, string>> $rows  the cells by column, keyed by the row's number in its file
     * @param string|null                          $label the label of the rows without one, to find the import again
     *
     * @return list<Coupon>
     *
     * @throws InvalidCoupon naming the refused rows, or when the offer is unknown or the rows are not 1 to 10 000
     */
    public function prepare(string $offer, iterable $rows, ?string $label = null): array
    {
        if (!$this->store->offer($offer) instanceof Offer) {
            throw InvalidCoupon::because(\sprintf('No offer is named %s.', $offer));
        }

        $now = $this->clock->now();
        $coupons = [];
        $seen = [];
        $refused = [];

        foreach ($rows as $number => $row) {
            if (Batches::MAX_BATCH === \count($coupons) + \count($refused)) {
                throw InvalidCoupon::because(\sprintf('An import holds 1 to %d codes.', Batches::MAX_BATCH));
            }

            try {
                $coupon = new Coupon(Code::of($row['code'] ?? ''), $offer, $this->terms($row, $label), $now);

                if (isset($seen[$coupon->code->value])) {
                    throw InvalidCoupon::because(\sprintf('The code %s is on row %d already.', $coupon->code->value, $seen[$coupon->code->value]));
                }

                $seen[$coupon->code->value] = $number;

                if ($this->store->find($coupon->code) instanceof Coupon) {
                    throw InvalidCoupon::because(\sprintf('A coupon has the code %s already.', $coupon->code->value));
                }

                $coupons[] = $coupon;
            } catch (InvalidCoupon $invalidCoupon) {
                $refused[] = \sprintf('row %d: %s', $number, $invalidCoupon->getMessage());
            }
        }

        if ([] !== $refused) {
            $more = \count($refused) - self::NAMED;

            throw InvalidCoupon::because(\sprintf('No code is imported. %s%s', implode(' ', \array_slice($refused, 0, self::NAMED)), $more > 0 ? \sprintf(' %d more rows are refused.', $more) : ''));
        }

        return [] === $coupons ? throw InvalidCoupon::because('The rows hold no code.') : $coupons;
    }

    /**
     * Checks the rows as `prepare()` does, then adds their coupons.
     *
     * @param iterable<int, array<string, string>> $rows  the cells by column, keyed by the row's number in its file
     * @param string|null                          $label the label of the rows without one, to find the import again
     *
     * @return list<Coupon>
     *
     * @throws InvalidCoupon as `prepare()` does, or when another coupon took a code meanwhile: the codes before it stay
     */
    public function import(string $offer, iterable $rows, ?string $label = null): array
    {
        $coupons = $this->prepare($offer, $rows, $label);

        foreach ($coupons as $coupon) {
            $this->store->add($coupon);
        }

        return $coupons;
    }

    /**
     * @param array<string, string> $row
     */
    private function terms(array $row, ?string $label): Terms
    {
        $unknown = array_diff(array_keys($row), self::COLUMNS);

        if ([] !== $unknown) {
            throw InvalidCoupon::because(\sprintf('The column %s is not one of %s.', implode(', ', $unknown), implode(', ', self::COLUMNS)));
        }

        return new Terms(
            $this->integer($row, 'max_uses'),
            $this->text($row, 'customer'),
            $this->yes($row, 'first_purchase_only'),
            $this->date($row, 'starts_at'),
            $this->date($row, 'ends_at'),
            label: $this->text($row, 'label') ?? $label,
            oncePerCustomer: $this->yes($row, 'once_per_customer'),
        );
    }

    /**
     * @param array<string, string> $row
     */
    private function text(array $row, string $column): ?string
    {
        $text = trim($row[$column] ?? '');

        return '' === $text ? null : $text;
    }

    /**
     * @param array<string, string> $row
     */
    private function integer(array $row, string $column): ?int
    {
        $text = $this->text($row, $column);

        if (null === $text) {
            return null;
        }

        // Trimmed already: no line feed to end it.
        return 1 === preg_match('/^\d{1,9}$/', $text) ? (int) $text : throw InvalidCoupon::because(\sprintf('%s is a whole number, not "%s".', $column, $text));
    }

    /**
     * @param array<string, string> $row
     */
    private function yes(array $row, string $column): bool
    {
        return match ($this->text($row, $column)) {
            null, '0', 'false' => false,
            '1', 'true' => true,
            default => throw InvalidCoupon::because(\sprintf('%s is 1 or 0, true or false.', $column)),
        };
    }

    /**
     * @param array<string, string> $row
     */
    private function date(array $row, string $column): ?DateTimeImmutable
    {
        $text = $this->text($row, $column);

        if (null === $text) {
            return null;
        }

        // createFromFormat() throws on a NUL byte, and reads more forms than one: the date must read back as written.
        $date = str_contains($text, "\0") ? null : DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $text);

        if ($date instanceof DateTimeImmutable && ($text === $date->format('Y-m-d\TH:i:sP') || $text === $date->format('Y-m-d\TH:i:s\Z'))) {
            return $date;
        }

        throw InvalidCoupon::because(\sprintf('%s is a date with its offset, such as 2026-12-31T23:59:59-05:00, not "%s".', $column, $text));
    }
}
