<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application\Rules;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\Money\Money;
use Phil\Rules\Fact\Facts;

/**
 * The facts a commerce rule reads, under the same names for price books, promotions, payment and delivery methods.
 *
 * A fact the sale does not know is left out rather than set to `null`: `fact.present` then tells a guest from a
 * customer, and any other condition on it fails with the reason `fact.missing` instead of comparing to nothing.
 */
final class SaleFacts
{
    /** The moment of the sale, a `DateTimeImmutable` for `date.compare`. */
    public const string MOMENT = 'moment';

    /** The customer group the sale is priced for. */
    public const string CUSTOMER_GROUP = 'customer_group';

    /** The channel: a site, a point of sale. */
    public const string CHANNEL = 'channel';

    /** The customer's stable identifier; absent for a guest. */
    public const string CUSTOMER = 'customer';

    /** Every group of the shopper, for `fact.contains`. */
    public const string GROUPS = 'groups';

    /** The quantity of the line priced, or of the whole cart. */
    public const string QUANTITY = 'quantity';

    /** The cart's subtotal in minor units, compared only when the currency is the one the rule also names. */
    public const string SUBTOTAL = 'subtotal';

    /** The ISO 4217 code of the sale's currency. */
    public const string CURRENCY = 'currency';

    /** The ISO 3166-1 alpha-2 code of the delivery country, upper case. */
    public const string COUNTRY = 'country';

    private function __construct()
    {
    }

    /**
     * The facts of a line the core prices.
     */
    public static function ofPricing(PricingContext $context, ?Shopper $shopper = null): Facts
    {
        return self::of($context->at, $context->customerGroup, $context->channel, $shopper, $context->quantity);
    }

    /**
     * The facts of a sale: a line priced, a cart at checkout choosing its payment or delivery method.
     *
     * @param array<string, mixed> $extra facts of the application's own, under names other than the ones above
     */
    public static function of(DateTimeImmutable $at, ?string $customerGroup = null, ?string $channel = null, ?Shopper $shopper = null, ?int $quantity = null, ?Money $subtotal = null, ?string $country = null, array $extra = []): Facts
    {
        $facts = [
            self::MOMENT => $at,
            self::CUSTOMER_GROUP => $customerGroup,
            self::CHANNEL => $channel,
            self::CUSTOMER => $shopper?->customer,
            self::GROUPS => $shopper?->groups,
            self::QUANTITY => $quantity,
            self::SUBTOTAL => $subtotal?->minorUnits,
            self::CURRENCY => $subtotal?->currency->code,
            self::COUNTRY => null === $country ? null : strtoupper($country),
        ];

        return Facts::of([...$extra, ...array_filter($facts, static fn (mixed $fact): bool => null !== $fact)]);
    }
}
