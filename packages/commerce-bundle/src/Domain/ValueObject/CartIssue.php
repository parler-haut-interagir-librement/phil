<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\ValueObject;

use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Exception\CurrencyMismatch;
use Phil\Money\Money;

/**
 * A problem found on a cart, kept on it until resolved: a line whose price changed, from the price the buyer saw to
 * the new one; a line no longer sold; a line past the units an order may hold; a payment method no longer accepted; a delivery method no longer offered.
 */
final readonly class CartIssue
{
    private function __construct(
        public CartIssueKind $kind,
        public ?SellableReference $line = null,
        public ?Money $seenPrice = null,
        public ?Money $newPrice = null,
        public ?string $paymentMethod = null,
        public ?string $deliveryMethod = null,
    ) {
    }

    /**
     * @param Money $seenPrice the unit price the buyer saw
     * @param Money $newPrice  the unit price the line takes now
     */
    public static function priceChanged(SellableReference $line, Money $seenPrice, Money $newPrice): self
    {
        if (!$seenPrice->currency->equals($newPrice->currency)) {
            throw CurrencyMismatch::between($seenPrice->currency, $newPrice->currency);
        }

        if ($seenPrice->equals($newPrice)) {
            throw InvalidValue::because(\sprintf('The price of %s did not change.', $line->value()));
        }

        return new self(CartIssueKind::PriceChanged, $line, $seenPrice, $newPrice);
    }

    public static function unavailable(SellableReference $line): self
    {
        return new self(CartIssueKind::Unavailable, $line);
    }

    public static function quantityAboveLimit(SellableReference $line): self
    {
        return new self(CartIssueKind::QuantityAboveLimit, $line);
    }

    public static function paymentMethodWithdrawn(string $method): self
    {
        return new self(CartIssueKind::PaymentMethodWithdrawn, paymentMethod: $method);
    }

    public static function deliveryMethodWithdrawn(string $method): self
    {
        return new self(CartIssueKind::DeliveryMethodWithdrawn, deliveryMethod: $method);
    }

    /**
     * @param array{kind: string, line: string|null, seen_price: int|null, new_price: int|null, payment_method: string|null, delivery_method?: string|null} $stored
     *                                                                                                                                                              an issue stored before 0.5.7 has no `delivery_method`
     */
    public static function fromArray(array $stored, Currency $currency): self
    {
        $line = null === $stored['line'] ? null : SellableReference::fromValue($stored['line']);

        return match (CartIssueKind::from($stored['kind'])) {
            CartIssueKind::PriceChanged => self::priceChanged(
                $line ?? throw InvalidValue::because('A stored price change names its line.'),
                Money::of($stored['seen_price'] ?? throw InvalidValue::because('A stored price change holds the price seen.'), $currency),
                Money::of($stored['new_price'] ?? throw InvalidValue::because('A stored price change holds the new price.'), $currency),
            ),
            CartIssueKind::Unavailable => self::unavailable($line ?? throw InvalidValue::because('A stored unavailable line names its line.')),
            CartIssueKind::QuantityAboveLimit => self::quantityAboveLimit($line ?? throw InvalidValue::because('A stored quantity above the limit names its line.')),
            CartIssueKind::PaymentMethodWithdrawn => self::paymentMethodWithdrawn($stored['payment_method'] ?? throw InvalidValue::because('A stored withdrawn payment method names it.')),
            CartIssueKind::DeliveryMethodWithdrawn => self::deliveryMethodWithdrawn($stored['delivery_method'] ?? throw InvalidValue::because('A stored withdrawn delivery method names it.')),
        };
    }

    /**
     * @return array{kind: string, line: string|null, seen_price: int|null, new_price: int|null, payment_method: string|null, delivery_method: string|null}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'line' => $this->line?->value(),
            'seen_price' => $this->seenPrice?->minorUnits,
            'new_price' => $this->newPrice?->minorUnits,
            'payment_method' => $this->paymentMethod,
            'delivery_method' => $this->deliveryMethod,
        ];
    }
}
