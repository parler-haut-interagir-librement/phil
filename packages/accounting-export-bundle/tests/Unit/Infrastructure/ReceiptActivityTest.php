<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AccountingExportBundle\Domain\ActivityKind;
use Phil\AccountingExportBundle\Infrastructure\Commerce\ReceiptActivity;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Receipt;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\Issuer;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReceiptActivity::class)]
final class ReceiptActivityTest extends TestCase
{
    public function testAReceiptIsASaleBeforeItsTaxes(): void
    {
        $activity = ReceiptActivity::of($this->receipt(false));

        self::assertSame(ActivityKind::Sale, $activity->kind);
        self::assertSame('R-1', $activity->reference);
        self::assertSame(3_000 + 1_000, $activity->net->minorUnits, 'The lines and the delivery.');
        self::assertSame(['GST' => 200, 'QST' => 399], array_map(static fn (Money $tax): int => $tax->minorUnits, $activity->taxes));
        self::assertSame(4_599, $activity->gross()->minorUnits);
    }

    public function testACreditNoteIsARefundInPositiveAmounts(): void
    {
        $receipt = $this->receipt(false);
        $activity = ReceiptActivity::of(Receipt::credit('CN-1', $receipt, [], new DateTimeImmutable('2026-12-03 UTC')));

        self::assertSame(ActivityKind::Refund, $activity->kind);
        self::assertSame('CN-1', $activity->reference);
        self::assertSame(4_000, $activity->net->minorUnits);
        self::assertSame(['GST' => 200, 'QST' => 399], array_map(static fn (Money $tax): int => $tax->minorUnits, $activity->taxes));
    }

    public function testATaxThePricesIncludedIsTakenOutOfTheSale(): void
    {
        $activity = ReceiptActivity::of($this->receipt(true));

        self::assertSame(['GST' => 200, 'QST' => 399], array_map(static fn (Money $tax): int => $tax->minorUnits, $activity->taxes));
        self::assertSame(4_000 - 599, $activity->net->minorUnits);
        self::assertSame(4_000, $activity->gross()->minorUnits, 'What the buyer paid.');
    }

    private function receipt(bool $included): Receipt
    {
        $cad = Currency::of('CAD');
        $order = Order::open('A-1', $cad);
        $order->add(Sellable::of(SellableReference::of('product', 'TEA'), 'Tea', Money::of(1_000, $cad), 'standard'), 3, Money::of(1_000, $cad));
        $order->replaceAdjustments(AdjustmentType::Shipping, [Adjustment::of(AdjustmentType::Shipping, 'Delivery', Money::of(1_000, $cad))]);
        $order->replaceAdjustments(AdjustmentType::Tax, [
            Adjustment::of(AdjustmentType::Tax, 'GST', Money::of(200, $cad), neutral: $included),
            Adjustment::of(AdjustmentType::Tax, 'QST', Money::of(399, $cad), neutral: $included),
        ]);
        $order->place(new DateTimeImmutable('2026-12-01 UTC'));

        return Receipt::issue('R-1', $order, Issuer::of('Shop'), new DateTimeImmutable('2026-12-01 UTC'));
    }
}
