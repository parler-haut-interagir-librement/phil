<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\ConfiguredTaxRates;
use Phil\CommerceBundle\Application\Port\TaxRateResolver;
use Phil\CommerceBundle\Application\TaxOrderProcessor;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\BillingAddress;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceLogisticsBundle\Application\ShippingTaxProcessor;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\TypedLineShipping;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxExemption;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ShippingTaxProcessor::class)]
final class ShippingTaxTest extends TestCase
{
    public function testDeliveryOfGoodsPaysGstAndQstBesideTheLineTaxes(): void
    {
        $order = $this->order(['goods' => 2_000], 1_000);

        $this->process($order);

        self::assertSame([['GST', 50, null], ['QST', 100, null]], $this->shippingTaxes($order));
        self::assertCount(2, array_filter($order->adjustments(AdjustmentType::Tax), static fn (Adjustment $tax): bool => $tax->line instanceof SellableReference));
        self::assertSame(2_000 + 100 + 200 + 1_000 + 150, $order->total()->minorUnits);
    }

    public function testDeliveryIsSharedAmongTheCategoriesOfWhatItCarries(): void
    {
        $order = $this->order(['books' => 3_000, 'goods' => 1_000], 800);

        $this->process($order);

        // Books pay GST only: 6.00 of the charge pays 0.30 of GST, the game's 2.00 pays 0.10 and 0.20 of QST.
        self::assertSame([['GST', 30, null], ['GST', 10, null], ['QST', 20, null]], $this->shippingTaxes($order));
    }

    public function testTheLeftoverCentsGoToTheLargestRemainders(): void
    {
        $order = $this->order(['a' => 100, 'b' => 100, 'c' => 200], 101);

        $this->process($order);

        // 101 by 1:1:2 is 25.25, 25.25 and 50.5: the half of c goes first, then the first quarter.
        self::assertSame([['ALL', 25, null], ['ALL', 25, null], ['ALL', 51, null]], $this->shippingTaxes($order));

        $even = $this->order(['a' => 100, 'b' => 100, 'c' => 100], 100);
        $this->process($even);

        self::assertSame([['ALL', 34, null], ['ALL', 33, null], ['ALL', 33, null]], $this->shippingTaxes($even));
    }

    public function testANumericCategoryKeepsItsName(): void
    {
        $order = $this->order(['42' => 1_000], 1_000);
        $rates = new class implements TaxRateResolver {
            #[Override]
            public function ratesFor(string $taxCategory, string $zone): array
            {
                return '42' === $taxCategory ? [TaxRate::ofPercent('ALL', '100')] : [];
            }
        };

        new ShippingTaxProcessor($rates)->process($order);

        self::assertSame([['ALL', 1_000, null]], $this->shippingTaxes($order));
    }

    public function testTheRemainderNotTheProductDecidesTheLeftoverCent(): void
    {
        $order = $this->order(['a' => 300, 'b' => 100], 7);

        $this->process($order);

        // 7 by 3:1 is 5.25 and 1.75: the cent goes to b, whose remainder is the larger.
        self::assertSame([['ALL', 5, null], ['ALL', 2, null]], $this->shippingTaxes($order));
    }

    public function testLinesOfOneCategoryAddUp(): void
    {
        $order = $this->order(['product:goods' => 1_000, 'kit:goods' => 1_000, 'books' => 2_000], 400);

        $this->process($order);

        self::assertSame([['GST', 10, null], ['QST', 20, null], ['GST', 10, null]], $this->shippingTaxes($order));
    }

    public function testOptionsCountInTheBase(): void
    {
        $order = $this->order(['books' => 1_000, 'goods' => 1_000], 300);
        $order->replaceAdjustments(AdjustmentType::Option, [Adjustment::of(AdjustmentType::Option, 'Foil', $this->cad(1_000), SellableReference::of('product', 'books'))]);

        $this->process($order);

        self::assertSame([['GST', 10, null], ['GST', 5, null], ['QST', 10, null]], $this->shippingTaxes($order));
    }

    public function testLinesThatDoNotShipTakeNoShare(): void
    {
        $order = $this->order(['service:books' => 9_000, 'goods' => 1_000], 1_000);

        $this->process($order, new TypedLineShipping(['service']));

        self::assertSame([['GST', 50, null], ['QST', 100, null]], $this->shippingTaxes($order));
    }

    public function testAnOrderOfLinesThatDoNotShipPaysNoDeliveryTax(): void
    {
        $order = $this->order(['service:goods' => 1_000], 1_000);

        $this->process($order, new TypedLineShipping(['service']));

        self::assertSame([], $this->shippingTaxes($order));
    }

    public function testFreeLinesLeaveTheChargeToTheFirstShippedCategory(): void
    {
        $order = $this->order(['books' => 0, 'goods' => 1_000], 1_000, -1_000);

        $this->process($order);

        self::assertSame([['GST', 50, null]], $this->shippingTaxes($order));
    }

    public function testALineBelowZeroCountsAsZero(): void
    {
        $order = $this->order(['goods' => 1_000, 'books' => 1_000], 1_000, -1_500);

        $this->process($order);

        self::assertSame([['GST', 50, null], ['QST', 100, null]], $this->shippingTaxes($order));
    }

    public function testNoZoneOrNoChargeMeansNoDeliveryTax(): void
    {
        $free = $this->order(['goods' => 1_000], 0);
        $this->process($free);
        self::assertSame([], $this->shippingTaxes($free));

        $none = $this->order(['goods' => 1_000], null);
        $this->process($none);
        self::assertSame([], $this->shippingTaxes($none));

        $nowhere = $this->order(['goods' => 1_000], 1_000);
        $nowhere->changeTaxZone(null);
        $this->process($nowhere);
        self::assertSame([], $this->shippingTaxes($nowhere));
    }

    public function testRunningAgainReplacesTheDeliveryTaxes(): void
    {
        $order = $this->order(['goods' => 2_000], 1_000);
        $processor = new ShippingTaxProcessor($this->rates());

        $this->process($order);
        $processor->process($order);

        self::assertSame([['GST', 50, null], ['QST', 100, null]], $this->shippingTaxes($order));
        self::assertCount(4, $order->adjustments(AdjustmentType::Tax));
    }

    public function testIncludedTaxesAreTakenOutOfTheChargeAndStayNeutral(): void
    {
        $order = $this->order(['goods' => 1_000], 1_000, 0, true);

        $this->process($order);

        self::assertSame([['GST', 44, null], ['QST', 87, null]], $this->shippingTaxes($order));
        self::assertSame([true, true], array_map(static fn (Adjustment $tax): bool => $tax->neutral, $this->shippingAdjustments($order)));
        self::assertSame(2_000, $order->total()->minorUnits);
    }

    public function testAChargedRefundOfDeliveryIsTaxedNegatively(): void
    {
        $order = $this->order(['a' => 100, 'b' => 100, 'c' => 100], -100);

        $this->process($order);

        self::assertSame([['ALL', -34, null], ['ALL', -33, null], ['ALL', -33, null]], $this->shippingTaxes($order));
    }

    /**
     * The delivery of goods to a reseller exempted from the QST pays the GST alone, until the exemption ends.
     */
    public function testTheRatesTheExemptionLiftsAreDroppedWhileItHolds(): void
    {
        $order = $this->order(['goods' => 2_000], 1_000);
        $order->changeBillingAddress(BillingAddress::of('Boutique du Dé'));
        $order->exemptFromTax(TaxExemption::verified('1234567890 TQ 0001', ['QST'], new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2027-01-01')));

        $clock = new MockClock('2026-12-31 23:59:59');
        $processor = new ShippingTaxProcessor($this->rates(), clock: $clock);

        $processor->process($order);

        self::assertSame([['GST', 50, null]], $this->shippingTaxes($order));

        $clock->modify('+1 second');
        $processor->process($order);

        self::assertSame([['GST', 50, null], ['QST', 100, null]], $this->shippingTaxes($order));
    }

    private function process(Order $order, ?TypedLineShipping $lineShipping = null): void
    {
        new TaxOrderProcessor($this->rates())->process($order);
        ($lineShipping instanceof TypedLineShipping ? new ShippingTaxProcessor($this->rates(), $lineShipping) : new ShippingTaxProcessor($this->rates()))->process($order);
    }

    private function rates(): ConfiguredTaxRates
    {
        return new ConfiguredTaxRates([
            'goods' => ['QC' => ['GST' => '5', 'QST' => '9.975']],
            'books' => ['QC' => ['GST' => '5']],
            'a' => ['QC' => ['ALL' => '100']],
            'b' => ['QC' => ['ALL' => '100']],
            'c' => ['QC' => ['ALL' => '100']],
        ]);
    }

    /**
     * @param array<array-key, int> $lines         the price of each line, keyed by its tax category, prefixed by its type
     * @param int|null              $shipping      the delivery charged, none when null
     * @param int                   $lastPromotion a promotion on the last line
     */
    private function order(array $lines, ?int $shipping, int $lastPromotion = 0, bool $taxIncluded = false): Order
    {
        $order = Order::open('1', Currency::of('CAD'));
        $order->changeTaxIncluded($taxIncluded);

        $reference = null;

        foreach ($lines as $key => $price) {
            [$type, $category] = str_contains((string) $key, ':') ? explode(':', (string) $key, 2) : ['product', (string) $key];
            $reference = SellableReference::of($type, $category);
            $order->add(Sellable::of($reference, ucfirst($category), $this->cad($price), $category), 1, $this->cad($price));
        }

        $order->changeTaxZone('QC');

        if (0 !== $lastPromotion && $reference instanceof SellableReference) {
            $order->replaceAdjustments(AdjustmentType::Promotion, [Adjustment::of(AdjustmentType::Promotion, 'Promo', $this->cad($lastPromotion), $reference)]);
        }

        if (null !== $shipping) {
            $order->replaceAdjustments(AdjustmentType::Shipping, [Adjustment::of(AdjustmentType::Shipping, 'Post', $this->cad($shipping))]);
        }

        return $order;
    }

    /**
     * @return list<Adjustment>
     */
    private function shippingAdjustments(Order $order): array
    {
        return array_values(array_filter($order->adjustments(AdjustmentType::Tax), static fn (Adjustment $tax): bool => ShippingTaxProcessor::ORIGIN === $tax->origin));
    }

    /**
     * @return list<array{string, int, string|null}>
     */
    private function shippingTaxes(Order $order): array
    {
        return array_map(static fn (Adjustment $tax): array => [$tax->label, $tax->amount->minorUnits, $tax->line?->value()], $this->shippingAdjustments($order));
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
