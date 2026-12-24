<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceStorefrontBundle\Application\ReviewFingerprint;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The fingerprint changes with anything the buyer reads on the review, and with nothing else.
 */
#[CoversClass(ReviewFingerprint::class)]
final class ReviewFingerprintTest extends TestCase
{
    /**
     * @param Closure(Order, Checkout): void $change
     */
    #[DataProvider('changes')]
    public function testWhatTheBuyerReadsChangesIt(Closure $change): void
    {
        $order = $this->order();
        $checkout = $this->checkout();
        $before = ReviewFingerprint::of($order, $checkout);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $before);

        $change($order, $checkout);

        self::assertNotSame($before, ReviewFingerprint::of($order, $checkout));
    }

    /**
     * @return iterable<string, array{Closure(Order, Checkout): void}>
     */
    public static function changes(): iterable
    {
        $dice = SellableReference::of('product', 'dice');
        $fees = static fn (Adjustment ...$fees): Closure => static fn (Order $order) => $order->replaceAdjustments(AdjustmentType::Fee, array_values($fees));

        yield 'a quantity, at the same total' => [static function (Order $order) use ($dice): void {
            $order->changeQuantity($dice, 4, self::cad(500));
        }];
        yield 'an item replaced by another of its price' => [static function (Order $order): void {
            $order->remove(SellableReference::of('product', 'map'));
            self::add($order, 'mat', 'Map', 1, 700);
        }];
        yield 'a description' => [static function (Order $order): void {
            $order->remove(SellableReference::of('product', 'map'));
            self::add($order, 'map', 'Old map', 1, 700);
        }];
        yield 'the delivery' => [static fn (Order $order) => $order->chooseDeliveryMethod('pickup')];
        yield 'the email' => [static fn (Order $order, Checkout $checkout) => $checkout->describe(EmailAddress::of('other@example.com'), self::address('1 Main Street'), false)];
        yield 'the address' => [static fn (Order $order, Checkout $checkout) => $checkout->describe(EmailAddress::of('buyer@example.com'), self::address('2 Main Street'), false)];
        yield 'a charge' => [$fees(Adjustment::of(AdjustmentType::Fee, 'Handling', self::cad(300)), Adjustment::of(AdjustmentType::Fee, 'Gift', self::cad(100)))];
        yield 'the label of a charge' => [$fees(Adjustment::of(AdjustmentType::Fee, 'Wrapping', self::cad(200)), Adjustment::of(AdjustmentType::Fee, 'Gift', self::cad(100)))];
        yield 'two charges that trade amounts' => [$fees(Adjustment::of(AdjustmentType::Fee, 'Handling', self::cad(100)), Adjustment::of(AdjustmentType::Fee, 'Gift', self::cad(200)))];
        yield 'the line of a charge' => [$fees(Adjustment::of(AdjustmentType::Fee, 'Handling', self::cad(200), $dice), Adjustment::of(AdjustmentType::Fee, 'Gift', self::cad(100)))];
        yield 'the type of a charge' => [static function (Order $order): void {
            $order->replaceAdjustments(AdjustmentType::Fee, [Adjustment::of(AdjustmentType::Fee, 'Gift', self::cad(100))]);
            $order->replaceAdjustments(AdjustmentType::Shipping, [Adjustment::of(AdjustmentType::Shipping, 'Handling', self::cad(200))]);
        }];
    }

    public function testTheSameOrderInAnotherSequenceIsTheSame(): void
    {
        $order = Order::open('SHOP-1', Currency::of('CAD'));
        self::add($order, 'map', 'Map', 1, 700);
        self::add($order, 'dice', 'Dice', 2, 1000);
        $order->chooseDeliveryMethod('post');
        $order->replaceAdjustments(AdjustmentType::Fee, [
            Adjustment::of(AdjustmentType::Fee, 'Gift', self::cad(100)),
            Adjustment::of(AdjustmentType::Fee, 'Handling', self::cad(200)),
        ]);

        self::assertSame(ReviewFingerprint::of($this->order(), $this->checkout()), ReviewFingerprint::of($order, $this->checkout()));
    }

    public function testAnotherOrderOfTheSameItemsIsAnother(): void
    {
        self::assertNotSame(ReviewFingerprint::of($this->order(), $this->checkout()), ReviewFingerprint::of($this->order('SHOP-2'), $this->checkout()));
    }

    public function testWhatTheBuyerDoesNotReadLeavesItAsItWas(): void
    {
        $order = $this->order();
        $order->remove(SellableReference::of('product', 'map'));
        self::add($order, 'map', 'Map', 1, 700, 'books');
        $order->replaceAdjustments(AdjustmentType::Fee, [
            Adjustment::of(AdjustmentType::Fee, 'Handling', self::cad(200), origin: 'handling:standard'),
            Adjustment::of(AdjustmentType::Fee, 'Gift', self::cad(100)),
        ]);

        self::assertSame(ReviewFingerprint::of($this->order(), $this->checkout()), ReviewFingerprint::of($order, $this->checkout()));
    }

    public function testACheckoutWithoutItsDetailsHasOneToo(): void
    {
        $empty = ReviewFingerprint::of($this->order(), Checkout::start('SHOP-1', new DateTimeImmutable()));

        self::assertNotSame(ReviewFingerprint::of($this->order(), $this->checkout()), $empty);
    }

    public function testATaxIncludedInThePricesChangesNothingTheBuyerPays(): void
    {
        $order = $this->order();
        $order->replaceAdjustments(AdjustmentType::Tax, [Adjustment::of(AdjustmentType::Tax, 'GST', self::cad(50), neutral: true)]);

        self::assertSame(ReviewFingerprint::of($this->order(), $this->checkout()), ReviewFingerprint::of($order, $this->checkout()));
    }

    private function order(string $number = 'SHOP-1'): Order
    {
        $order = Order::open($number, Currency::of('CAD'));
        self::add($order, 'dice', 'Dice', 2, 1000);
        self::add($order, 'map', 'Map', 1, 700);
        $order->chooseDeliveryMethod('post');
        $order->replaceAdjustments(AdjustmentType::Fee, [
            Adjustment::of(AdjustmentType::Fee, 'Handling', self::cad(200)),
            Adjustment::of(AdjustmentType::Fee, 'Gift', self::cad(100)),
        ]);

        return $order;
    }

    private function checkout(): Checkout
    {
        $checkout = Checkout::start('SHOP-1', new DateTimeImmutable('2026-12-08 20:00:00 UTC'));
        $checkout->describe(EmailAddress::of('buyer@example.com'), self::address('1 Main Street'), false);

        return $checkout;
    }

    private static function add(Order $order, string $id, string $description, int $quantity, int $price, string $taxCategory = 'goods'): void
    {
        $order->add(Sellable::of(SellableReference::of('product', $id), $description, self::cad($price), $taxCategory), $quantity, self::cad($price));
    }

    private static function address(string $line1): ShippingAddress
    {
        return ShippingAddress::of('Ada Lovelace', $line1, '', 'Montreal', 'QC', 'H2X 1Y4', 'CA');
    }

    private static function cad(int $cents): Money
    {
        return Money::of($cents, Currency::of('CAD'));
    }
}
