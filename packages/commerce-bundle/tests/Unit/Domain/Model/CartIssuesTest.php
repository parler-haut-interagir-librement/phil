<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Domain\Model;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Exception\CurrencyMismatch;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Order::class)]
#[CoversClass(CartIssue::class)]
#[CoversClass(OrderLocked::class)]
final class CartIssuesTest extends TestCase
{
    public function testAnIssueIsStoredAndReadBack(): void
    {
        $issues = [
            CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_200)),
            CartIssue::unavailable($this->dice()),
            CartIssue::paymentMethodWithdrawn('card'),
            CartIssue::deliveryMethodWithdrawn('courier'),
            CartIssue::quantityAboveLimit($this->dice()),
        ];

        self::assertSame(['kind' => 'price_changed', 'line' => 'product:dice', 'seen_price' => 1_000, 'new_price' => 1_200, 'payment_method' => null, 'delivery_method' => null], $issues[0]->toArray());
        self::assertSame(['kind' => 'unavailable', 'line' => 'product:dice', 'seen_price' => null, 'new_price' => null, 'payment_method' => null, 'delivery_method' => null], $issues[1]->toArray());
        self::assertSame(['kind' => 'payment_method_withdrawn', 'line' => null, 'seen_price' => null, 'new_price' => null, 'payment_method' => 'card', 'delivery_method' => null], $issues[2]->toArray());
        self::assertSame(['kind' => 'delivery_method_withdrawn', 'line' => null, 'seen_price' => null, 'new_price' => null, 'payment_method' => null, 'delivery_method' => 'courier'], $issues[3]->toArray());
        self::assertSame(['kind' => 'quantity_above_limit', 'line' => 'product:dice', 'seen_price' => null, 'new_price' => null, 'payment_method' => null, 'delivery_method' => null], $issues[4]->toArray());

        foreach ($issues as $issue) {
            self::assertEquals($issue, CartIssue::fromArray($issue->toArray(), Currency::of('CAD')));
        }
    }

    public function testAPriceChangedFromOneCurrencyToAnotherIsRefused(): void
    {
        $this->expectException(CurrencyMismatch::class);

        CartIssue::priceChanged($this->dice(), $this->cad(1_000), Money::of(1_200, Currency::of('USD')));
    }

    public function testAPriceThatDidNotChangeIsNoIssue(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('The price of product:dice did not change.');

        CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_000));
    }

    /**
     * @return iterable<string, array{array{kind: string, line: string|null, seen_price: int|null, new_price: int|null, payment_method: string|null}, string}>
     */
    public static function incompleteIssues(): iterable
    {
        $price = ['kind' => 'price_changed', 'line' => 'product:dice', 'seen_price' => 1_000, 'new_price' => 1_200, 'payment_method' => null];

        yield 'a price change without its line' => [['line' => null] + $price, 'A stored price change names its line.'];
        yield 'a price change without the price seen' => [['seen_price' => null] + $price, 'A stored price change holds the price seen.'];
        yield 'a price change without the new price' => [['new_price' => null] + $price, 'A stored price change holds the new price.'];
        yield 'an unavailable line without its line' => [['kind' => 'unavailable', 'line' => null] + $price, 'A stored unavailable line names its line.'];
        yield 'a quantity above the limit without its line' => [['kind' => 'quantity_above_limit', 'line' => null] + $price, 'A stored quantity above the limit names its line.'];
        yield 'a withdrawn method without its name' => [['kind' => 'payment_method_withdrawn'] + $price, 'A stored withdrawn payment method names it.'];
    }

    /**
     * @param array{kind: string, line: string|null, seen_price: int|null, new_price: int|null, payment_method: string|null} $stored
     */
    #[DataProvider('incompleteIssues')]
    public function testAnIncompleteStoredIssueIsRefused(array $stored, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs($message);

        CartIssue::fromArray($stored, Currency::of('CAD'));
    }

    public function testACartKeepsOneIssuePerLineAndKind(): void
    {
        $order = $this->cart();
        $order->raise(CartIssue::unavailable($this->dice()));
        $order->raise(CartIssue::unavailable($this->dice()));
        $order->raise(CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_200)));
        $order->raise(CartIssue::priceChanged($this->dice(), $this->cad(1_200), $this->cad(1_500)));

        self::assertEquals([CartIssue::unavailable($this->dice()), CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_500))], $order->issues());

        $order->resolve(CartIssueKind::Unavailable, $this->dice());
        $order->resolve(CartIssueKind::Unavailable, $this->dice());

        self::assertEquals([CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_500))], $order->issues());
    }

    public function testAPriceBackToThePriceSeenResolvesItsIssueAlone(): void
    {
        $order = $this->cart();
        $order->raise(CartIssue::unavailable($this->dice()));
        $order->raise(CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_200)));
        $order->raise(CartIssue::paymentMethodWithdrawn('card'));
        $order->raise(CartIssue::priceChanged($this->dice(), $this->cad(1_200), $this->cad(1_000)));

        self::assertEquals([CartIssue::unavailable($this->dice()), CartIssue::paymentMethodWithdrawn('card')], $order->issues());
    }

    public function testRemovingALineResolvesItsIssues(): void
    {
        $order = $this->cart();
        $order->add(Sellable::of(SellableReference::of('product', 'mat'), 'Mat', $this->cad(3_000), 'goods'), 1, $this->cad(3_000));
        $order->raise(CartIssue::unavailable($this->dice()));
        $order->raise(CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_200)));
        $order->raise(CartIssue::unavailable(SellableReference::of('product', 'mat')));

        $order->remove($this->dice());

        self::assertEquals([CartIssue::unavailable(SellableReference::of('product', 'mat'))], $order->issues());
    }

    public function testTheMethodChosenResolvesItsWithdrawal(): void
    {
        $order = $this->cart();
        self::assertNull($order->paymentMethod());

        $order->choosePaymentMethod('card');
        $order->raise(CartIssue::unavailable($this->dice()));
        $order->raise(CartIssue::paymentMethodWithdrawn('card'));
        $order->resolve(CartIssueKind::PaymentMethodWithdrawn, $this->dice());

        self::assertCount(2, $order->issues());

        $order->resolve(CartIssueKind::PaymentMethodWithdrawn);

        self::assertEquals([CartIssue::unavailable($this->dice())], $order->issues());

        $order->raise(CartIssue::paymentMethodWithdrawn('card'));
        $order->choosePaymentMethod('interac');

        self::assertSame('interac', $order->paymentMethod());
        self::assertEquals([CartIssue::unavailable($this->dice())], $order->issues());

        $order->choosePaymentMethod(null);

        self::assertNull($order->paymentMethod());
    }

    public function testTheIssuesLeftAfterAMethodIsChosenStayAList(): void
    {
        $order = $this->cart();
        $order->raise(CartIssue::paymentMethodWithdrawn('card'));
        $order->raise(CartIssue::unavailable($this->dice()));
        $order->choosePaymentMethod('interac');

        self::assertEquals([CartIssue::unavailable($this->dice())], $order->issues());
    }

    public function testAMethodNameIsVisibleAscii(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('"carte bancaire" is not a payment method: 1 to 64 visible ASCII characters.');

        $this->cart()->choosePaymentMethod('carte bancaire');
    }

    public function testAcknowledgingResolvesOnlyThePriceChanges(): void
    {
        $order = $this->cart();
        $order->raise(CartIssue::priceChanged($this->dice(), $this->cad(1_000), $this->cad(1_200)));
        $order->raise(CartIssue::unavailable($this->dice()));

        $order->acknowledgePriceChanges();

        self::assertEquals([CartIssue::unavailable($this->dice())], $order->issues());
    }

    public function testAPriceInAnotherCurrencyIsRefused(): void
    {
        $this->expectException(CurrencyMismatch::class);

        $this->cart()->raise(CartIssue::priceChanged($this->dice(), Money::of(1_000, Currency::of('USD')), Money::of(1_200, Currency::of('USD'))));
    }

    public function testACartWithAnIssueIsNotPlaced(): void
    {
        $order = $this->cart();
        $order->raise(CartIssue::unavailable($this->dice()));

        $this->expectException(OrderLocked::class);
        $this->expectExceptionMessageIs('The order 1 has 1 issue(s) left — unavailable —: resolve them before it is quoted or placed.');

        $order->place(new DateTimeImmutable('2026-12-08T15:00:00Z'));
    }

    public function testTheRefusalNamesEachKindOnce(): void
    {
        $order = $this->cart();
        $order->add(Sellable::of(SellableReference::of('product', 'mat'), 'Mat', $this->cad(3_000), 'goods'), 1, $this->cad(3_000));
        $order->raise(CartIssue::unavailable($this->dice()));
        $order->raise(CartIssue::unavailable(SellableReference::of('product', 'mat')));

        $this->expectException(OrderLocked::class);
        $this->expectExceptionMessageIs('The order 1 has 2 issue(s) left — unavailable —: resolve them before it is quoted or placed.');

        $order->place(new DateTimeImmutable('2026-12-08T15:00:00Z'));
    }

    public function testACartWithAnIssueIsNotQuoted(): void
    {
        $order = $this->cart();
        $order->raise(CartIssue::paymentMethodWithdrawn('card'));

        $this->expectException(OrderLocked::class);
        $this->expectExceptionMessageIs('The order 1 has 1 issue(s) left — payment_method_withdrawn —: resolve them before it is quoted or placed.');

        $order->quote();
    }

    public function testOnlyACartTakesIssues(): void
    {
        $order = $this->cart();
        $order->place(new DateTimeImmutable('2026-12-08T15:00:00Z'));

        foreach ([
            static fn () => $order->raise(CartIssue::unavailable(SellableReference::of('product', 'dice'))),
            static fn () => $order->resolve(CartIssueKind::Unavailable),
            $order->acknowledgePriceChanges(...),
            static fn () => $order->choosePaymentMethod('card'),
        ] as $change) {
            try {
                $change();
                self::fail('A placed order changes its issues.');
            } catch (OrderLocked $orderLocked) {
                self::assertSame('The order 1 is placed: its lines and adjustments no longer change.', $orderLocked->getMessage());
            }
        }
    }

    private function cart(): Order
    {
        $order = Order::open('1', Currency::of('CAD'));
        $order->add(Sellable::of($this->dice(), 'Dice', $this->cad(1_000), 'goods'), 2, $this->cad(1_000));

        return $order;
    }

    private function dice(): SellableReference
    {
        return SellableReference::of('product', 'dice');
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
