<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\Money\Currency;
use Phil\Money\Money;

final class Gifts
{
    private function __construct()
    {
    }

    public static function gift(string $order = 'A-1', int $amount = 2_500, ?string $customer = 'customer-1', string $at = '2026-12-01T10:00:00Z', ?Tribute $tribute = null, bool $anonymous = false, string $fund = 'general', bool $monthly = false, string $currency = 'CAD', ?string $message = null): Donation
    {
        return new Donation(
            Donation::idFor($order, 1),
            $fund,
            self::money($amount, $currency),
            $monthly ? Frequency::Monthly : Frequency::OneTime,
            $order,
            $customer,
            new DateTimeImmutable($at),
            $monthly ? Pledge::idFor($order, $fund) : null,
            $tribute,
            $message,
            anonymous: $anonymous,
        );
    }

    public static function pledge(string $order = 'A-1', ?string $customer = 'customer-1', string $at = '2026-01-15T10:00:00Z', string $fund = 'general'): Pledge
    {
        return new Pledge(Pledge::idFor($order, $fund), $fund, self::money(2_500), $customer, new DateTimeImmutable($at));
    }

    public static function money(int $minor, string $currency = 'CAD'): Money
    {
        return Money::of($minor, Currency::of($currency));
    }
}
