<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Domain\Model;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Receipt;
use Phil\CommerceBundle\Domain\ValueObject\BillingAddress;
use Phil\CommerceBundle\Domain\ValueObject\Issuer;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Domain\ValueObject\StoredTaxExemption;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxExemption;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A tax exemption verified on a proof, given to a cart for its billing address, frozen with the placed order and
 * mentioned by its receipts.
 */
#[CoversClass(Order::class)]
#[CoversClass(Receipt::class)]
#[CoversClass(OrderLocked::class)]
#[CoversClass(BillingAddress::class)]
#[CoversClass(StoredTaxExemption::class)]
final class TaxExemptionOnOrderTest extends TestCase
{
    public function testACartKeepsItsBillingAddressAndExemption(): void
    {
        $order = $this->cart();
        self::assertNull($order->billingAddress());
        self::assertNull($order->taxExemption());

        $order->changeBillingAddress($this->address());
        $order->exemptFromTax($this->exemption());

        self::assertEquals($this->address(), $order->billingAddress());
        self::assertEquals($this->exemption(), $order->taxExemption());

        $order->exemptFromTax(null);

        self::assertNull($order->taxExemption());
        self::assertEquals($this->address(), $order->billingAddress());
    }

    public function testAnExemptionNeedsABillingAddress(): void
    {
        $this->expectException(OrderLocked::class);
        $this->expectExceptionMessageIsOrContains('The order 2026-0001 has no billing address: a tax exemption is given for the address the buyer bills to.');

        $this->cart()->exemptFromTax($this->exemption());
    }

    public function testTakingNoExemptionAwayNeedsNoAddress(): void
    {
        $order = $this->cart();

        $order->exemptFromTax(null);

        self::assertNull($order->taxExemption());
    }

    public function testAnotherBillingAddressWithdrawsTheExemption(): void
    {
        $order = $this->exemptCart();

        $order->changeBillingAddress(BillingAddress::of('Boutique du Dé', ['99 boulevard Laurier', 'Québec QC  G1V 2M2']));

        self::assertNull($order->taxExemption());
    }

    public function testNoBillingAddressWithdrawsTheExemption(): void
    {
        $order = $this->exemptCart();

        $order->changeBillingAddress(null);

        self::assertNull($order->billingAddress());
        self::assertNull($order->taxExemption());
    }

    public function testTheSameBillingAddressKeepsTheExemption(): void
    {
        $order = $this->exemptCart();

        $order->changeBillingAddress($this->address());

        self::assertEquals($this->exemption(), $order->taxExemption());
    }

    public function testThePlacedOrderFreezesItsAddressAndExemption(): void
    {
        $order = $this->exemptCart();
        $order->place(new DateTimeImmutable('2026-12-10T15:00:00Z'));

        foreach ([static fn () => $order->changeBillingAddress(null), static fn () => $order->exemptFromTax(null)] as $change) {
            try {
                $change();
                self::fail('A placed order kept changing.');
            } catch (OrderLocked $locked) {
                self::assertStringContainsString('is placed', $locked->getMessage());
            }
        }

        self::assertEquals($this->exemption(), $order->taxExemption());
        self::assertEquals($this->address(), $order->billingAddress());
    }

    public function testTheRatesDueDropWhatTheExemptionLiftsWhileItHolds(): void
    {
        $rates = [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')];
        $cart = $this->cart();
        $exempt = $this->exemptCart();

        self::assertSame($rates, $cart->taxRatesDue($rates, new DateTimeImmutable('2026-12-10')));
        self::assertSame([$rates[0]], $exempt->taxRatesDue($rates, new DateTimeImmutable('2026-12-10')));
        self::assertSame($rates, $exempt->taxRatesDue($rates, new DateTimeImmutable('2027-01-01')));
    }

    public function testAReceiptMentionsTheExemptionAndCopiesTheAddress(): void
    {
        $order = $this->exemptCart();
        $order->place(new DateTimeImmutable('2026-12-10T15:00:00Z'));

        $receipt = Receipt::issue('R-00000001', $order, $this->issuer(), new DateTimeImmutable('2026-12-10T15:01:00Z'));
        $note = Receipt::credit('C-00000001', $receipt, [], new DateTimeImmutable('2026-12-11T09:00:00Z'));

        self::assertEquals($this->address(), $receipt->billingAddress());
        self::assertEquals($this->exemption(), $receipt->taxExemption());
        self::assertEquals($this->address(), $note->billingAddress());
        self::assertEquals($this->exemption(), $note->taxExemption());
    }

    /**
     * Issued after the exemption ended, the receipt of an order placed while it held still mentions it.
     */
    public function testTheExemptionIsJudgedWhenTheOrderWasPlaced(): void
    {
        $order = $this->exemptCart();
        $order->place(new DateTimeImmutable('2026-12-31T23:00:00Z'));

        $receipt = Receipt::issue('R-00000001', $order, $this->issuer(), new DateTimeImmutable('2027-01-02T10:00:00Z'));

        self::assertEquals($this->exemption(), $receipt->taxExemption());
    }

    /**
     * An exemption that had lapsed when the order was placed lifted no tax: the receipt does not claim it.
     */
    public function testALapsedExemptionIsNotMentioned(): void
    {
        $order = $this->exemptCart();
        $order->place(new DateTimeImmutable('2027-01-01T00:00:00Z'));

        $receipt = Receipt::issue('R-00000001', $order, $this->issuer(), new DateTimeImmutable('2026-12-31T10:00:00Z'));

        self::assertNull($receipt->taxExemption());
        self::assertEquals($this->address(), $receipt->billingAddress());
    }

    public function testAReceiptOfAnOrderWithoutAddressHasNone(): void
    {
        $order = $this->cart();
        $order->place(new DateTimeImmutable('2026-12-10T15:00:00Z'));

        $receipt = Receipt::issue('R-00000001', $order, $this->issuer(), new DateTimeImmutable('2026-12-10T15:01:00Z'));
        $note = Receipt::credit('C-00000001', $receipt, [], new DateTimeImmutable('2026-12-11T09:00:00Z'));

        self::assertNull($receipt->billingAddress());
        self::assertNull($receipt->taxExemption());
        self::assertNull($note->billingAddress());
        self::assertNull($note->taxExemption());
    }

    public function testABillingAddressKeepsItsNameAndLines(): void
    {
        $address = BillingAddress::of(str_repeat('é', 255), array_fill(0, 8, 'Ligne'));

        self::assertSame(str_repeat('é', 255), $address->name);
        self::assertSame(array_fill(0, 8, 'Ligne'), $address->lines);
        self::assertSame(['name' => $address->name, 'lines' => $address->lines], $address->toArray());
        self::assertEquals($address, BillingAddress::fromArray($address->toArray()));
        self::assertSame([], BillingAddress::of('Boutique')->lines);
        self::assertTrue($address->equals(BillingAddress::fromArray($address->toArray())));
        self::assertFalse($address->equals(BillingAddress::of($address->name)));
    }

    public function testABillingAddressHasAtMostEightLines(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A billing address has at most 8 lines.');

        BillingAddress::of('Boutique', array_fill(0, 9, 'Ligne'));
    }

    /**
     * @param list<string> $lines
     */
    #[DataProvider('unprintable')]
    public function testANameOrLineThatCannotBePrintedIsRefused(string $name, array $lines): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The name and each line of a billing address hold 1 to 255 characters on one line.');

        BillingAddress::of($name, $lines);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function unprintable(): iterable
    {
        yield 'blank name' => [' ', []];
        yield 'blank line' => ['Boutique', ['12 rue Principale', '  ']];
        yield 'name too long' => [str_repeat('é', 256), []];
        yield 'line too long' => ['Boutique', [str_repeat('a', 256)]];
        yield 'line break' => ["Boutique\ndu Dé", []];
        yield 'trailing line break' => ['Boutique', ["12 rue Principale\n"]];
        yield 'control in a line' => ['Boutique', ["12 rue\tPrincipale"]];
        yield 'invalid UTF-8' => ["Boutique \xC3", []];
    }

    public function testAStoredExemptionReadsBackToTheMicrosecond(): void
    {
        $exemption = TaxExemption::verified('R-1', ['GST', 'QST'], new DateTimeImmutable('2026-12-01T10:15:30.123456-05:00'), new DateTimeImmutable('2026-12-01T00:00:00-05:00'));
        $stored = StoredTaxExemption::toArray($exemption);

        self::assertSame([
            'number' => 'R-1',
            'codes' => ['GST', 'QST'],
            'verified_at' => '2026-12-01T10:15:30.123456-05:00',
            'valid_from' => '2026-12-01T00:00:00.000000-05:00',
            'valid_until' => null,
        ], $stored);
        self::assertEquals($exemption, StoredTaxExemption::fromArray($stored));
        self::assertSame($stored, StoredTaxExemption::toArray(StoredTaxExemption::fromArray($stored)));
    }

    #[DataProvider('instantsNotStored')]
    public function testAnInstantNoCodeStoredIsRefused(string $instant): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not an instant a tax exemption was stored with.', $instant));

        StoredTaxExemption::fromArray(['number' => 'R-1', 'codes' => ['GST'], 'verified_at' => '2026-12-01T00:00:00.000000+00:00', 'valid_from' => '2026-12-01T00:00:00.000000+00:00', 'valid_until' => $instant]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function instantsNotStored(): iterable
    {
        yield 'no microseconds' => ['2027-01-01T00:00:00+00:00'];
        yield 'a date that overflows' => ['2027-02-30T00:00:00.000000+00:00'];
        yield 'garbage' => ['tomorrow'];
        yield 'trailing text' => ['2027-01-01T00:00:00.000000+00:00 '];
    }

    private function cart(): Order
    {
        $order = Order::open('2026-0001', Currency::of('CAD'));
        $price = Money::of(1_000, Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $price, 'goods'), 1, $price);

        return $order;
    }

    private function exemptCart(): Order
    {
        $order = $this->cart();
        $order->changeBillingAddress($this->address());
        $order->exemptFromTax($this->exemption());

        return $order;
    }

    private function address(): BillingAddress
    {
        return BillingAddress::of('Boutique du Dé', ['12 rue Principale', 'Québec QC  G1R 1A1']);
    }

    /**
     * The QST alone, for December 2026.
     */
    private function exemption(): TaxExemption
    {
        return TaxExemption::verified('1234567890 TQ 0001', ['QST'], new DateTimeImmutable('2026-11-30T14:00:00.000000+00:00'), new DateTimeImmutable('2026-12-01T00:00:00.000000+00:00'), new DateTimeImmutable('2027-01-01T00:00:00.000000+00:00'));
    }

    private function issuer(): Issuer
    {
        return Issuer::of('Le Magasin', ['1 rue Principale', 'Québec QC'], ['GST' => '123456789 RT0001', 'QST' => '1234567890 TQ0001']);
    }
}
