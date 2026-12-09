<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Fixtures;

use DateTimeImmutable;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Item;
use Phil\CouponsBundle\Domain\Purchase;
use Phil\CouponsBundle\Domain\Redemption;
use Phil\CouponsBundle\Domain\Terms;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The values the tests share: amounts in Canadian dollars, purchases, coupons and uses.
 */
final class Shop
{
    public const string NOW = '2026-12-05 10:00:00 UTC';

    public static function cad(int $cents): Money
    {
        return Money::of($cents, Currency::of('CAD'));
    }

    public static function usd(int $cents): Money
    {
        return Money::of($cents, Currency::of('USD'));
    }

    public static function at(string $date = self::NOW): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }

    /**
     * @param array<string, int> $items cents by reference
     */
    public static function purchase(array $items = ['donation' => 10_000], ?string $customer = null, bool $first = false): Purchase
    {
        return new Purchase(
            Currency::of('CAD'),
            array_map(static fn (string $reference, int $cents): Item => new Item($reference, self::cad($cents)), array_keys($items), array_values($items)),
            $customer,
            $first,
        );
    }

    public static function coupon(string $code = 'SPRING26', string $offer = 'spring', Terms $terms = new Terms(), ?string $source = null, int $uses = 0, int $spent = 0, bool $archived = false): Coupon
    {
        return new Coupon(Code::of($code), $offer, $terms, self::at(), $source, $uses, $spent, $archived);
    }

    public static function redemption(string $code = 'SPRING26', string $order = 'order-1', int $cents = 1_000, ?string $customer = 'member-1'): Redemption
    {
        return new Redemption(Code::of($code), $order, $customer, self::cad($cents), self::at());
    }
}
