<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\LineOptions;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\SellableOffers;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\Port\QuickOrderThrottle;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\Money\Currency;

/**
 * A quick order on a catalogue and a code table of its own, through the core's real `OrderModifier`.
 */
final readonly class Shop
{
    public Catalogue $catalogue;

    public Codes $codes;

    public ClosedDoor $door;

    public OrderModifier $modifier;

    public QuickOrder $quickOrder;

    public function __construct(int $maxLines = QuickOrder::MAX_LINES, int $maxBytes = QuickOrder::MAX_BYTES, ?QuickOrderThrottle $throttle = null)
    {
        $this->catalogue = new Catalogue();
        $this->codes = new Codes();
        $this->door = new ClosedDoor();
        $this->modifier = new OrderModifier([$this->catalogue], [], [], [$this->catalogue], new LineOptions([$this->catalogue]));
        $this->quickOrder = new QuickOrder($this->codes, $this->modifier, [$this->catalogue], new SellableOffers([$this->catalogue]), $maxLines, $maxBytes, $throttle, $this->door);
    }

    public static function at(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-08T12:00:00Z');
    }

    public static function cart(string $number = 'C-1'): Order
    {
        return Order::open($number, Currency::of('CAD'));
    }

    public function put(Order $cart, SellableReference $reference, int $quantity): void
    {
        $this->modifier->add($cart, $reference, $quantity, PricingContext::of(1, self::at()));
    }

    /**
     * A placed order of the customer, one line per reference.
     *
     * @param array<string, int> $quantities units by SKU
     */
    public function pastOrder(string $customer, array $quantities, string $number = 'P-1'): Order
    {
        $order = self::cart($number);
        $order->assignCustomer($customer);

        foreach ($quantities as $sku => $quantity) {
            $this->put($order, $this->catalogue->sell($sku), $quantity);
        }

        $order->place(self::at());

        return $order;
    }
}
