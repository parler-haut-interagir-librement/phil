<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain\ValueObject;

use Phil\AccountingExportBundle\Domain\ActivityKind;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * One movement of a payout, every amount positive whatever its direction: a sale or a refund with its amount before
 * taxes and each tax by rate code, a fee, a gift card sold. The kind says which way it moves the deposit.
 */
final readonly class Activity
{
    /**
     * @param array<string, Money> $taxes rate code → amount
     */
    private function __construct(
        public ActivityKind $kind,
        public string $reference,
        public Money $net,
        public array $taxes,
    ) {
    }

    /**
     * @param array<string, Money> $taxes rate code → amount
     */
    public static function sale(string $reference, Money $net, array $taxes = []): self
    {
        return self::of(ActivityKind::Sale, $reference, $net, $taxes);
    }

    /**
     * @param array<string, Money> $taxes rate code → amount, positive: what the refund gives back
     */
    public static function refund(string $reference, Money $net, array $taxes = []): self
    {
        return self::of(ActivityKind::Refund, $reference, $net, $taxes);
    }

    public static function fee(string $reference, Money $amount): self
    {
        return self::of(ActivityKind::Fee, $reference, $amount, []);
    }

    public static function giftCardSold(string $reference, Money $amount): self
    {
        return self::of(ActivityKind::GiftCardSold, $reference, $amount, []);
    }

    public function currency(): Currency
    {
        return $this->net->currency;
    }

    /**
     * The amount with its taxes: what the customer paid, or got back.
     */
    public function gross(): Money
    {
        return Money::sum($this->net, ...$this->taxes);
    }

    /**
     * @param array<string, Money> $taxes
     */
    private static function of(ActivityKind $kind, string $reference, Money $net, array $taxes): self
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,64}$/D', $reference)) {
            throw InvalidEntry::because('An activity reference is 1 to 64 visible ASCII characters.');
        }

        foreach ([$net, ...$taxes] as $amount) {
            if ($amount->isNegative() || !$amount->currency->equals($net->currency)) {
                throw InvalidEntry::because(\sprintf('The amounts of the activity "%s" are zero or above, in one currency.', $reference));
            }
        }

        foreach (array_keys($taxes) as $code) {
            if (1 !== preg_match('/^[A-Z][A-Z0-9_-]{0,31}$/D', $code)) {
                throw InvalidEntry::because(\sprintf('"%s" is not a tax rate code.', $code));
            }
        }

        return new self($kind, $reference, $net, $taxes);
    }
}
