<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\OrderLifecycle;
use Phil\CommerceBundle\Application\OrderMarkingStore;
use Phil\CommerceBundle\Application\OrderWorkflow;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommercePosBundle\Application\OfflineSale;
use Phil\CommercePosBundle\Application\OfflineSales;
use Phil\CommercePosBundle\Application\RegisterCheckout;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\ImportedSale;
use Phil\CommercePosBundle\Tests\Unit\Support\StockRoom;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The goods of a sale rung up offline already left with the customer: the stock of the server no longer refuses it.
 */
#[CoversClass(ImportedSale::class)]
#[CoversClass(OfflineSales::class)]
#[CoversClass(RegisterCheckout::class)]
final class OfflineSaleStockTest extends TestCase
{
    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-11-03 10:00:00');
    }

    public function testASaleTheStockNoLongerCoversIsImportedAndSaysSo(): void
    {
        $till = new Till(stocks: [new StockRoom(['TEA' => 1, 'MUG' => 1])]);

        $imported = $this->import($till, $this->open($till));

        self::assertSame([['product:TEA' => 2], 0], [$imported->shortLines, $imported->discrepancy->minorUnits]);
        $order = $till->orders->find('sale-1');
        self::assertSame([OrderState::Placed, []], [$order?->state(), $order?->issues()]);
        self::assertCount(1, $till->pos->sales);
        self::assertCount(1, $till->pos->payments);
    }

    public function testEveryLineTheStockNoLongerCoversIsNamed(): void
    {
        $till = new Till(stocks: [new StockRoom(['TEA' => 1, 'MUG' => 0])]);

        self::assertSame(['product:TEA' => 2, 'product:MUG' => 1], $this->import($till, $this->open($till))->shortLines);
    }

    public function testASaleTheStockCoversIsShortOfNothing(): void
    {
        $till = new Till(stocks: [new StockRoom(['TEA' => 2])]);

        self::assertSame([], $this->import($till, $this->open($till))->shortLines);
    }

    /**
     * The workflow of the core places it, with its events, as any other sale.
     */
    #[DataProvider('stocks')]
    public function testItIsPlacedThroughTheWorkflow(int $left): void
    {
        $dispatcher = new EventDispatcher();
        $placed = 0;
        $dispatcher->addListener('workflow.phil_commerce_order.completed.place', static function () use (&$placed): void {
            ++$placed;
        });
        $till = new Till(stocks: [new StockRoom(['TEA' => $left])], lifecycle: new OrderLifecycle(OrderWorkflow::create(new OrderMarkingStore(), $dispatcher)));

        $this->import($till, $this->open($till));

        self::assertSame([1, OrderState::Placed], [$placed, $till->orders->find('sale-1')?->state()]);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function stocks(): iterable
    {
        yield 'short' => [0];
        yield 'covered' => [2];
    }

    public function testASaleRungUpAtTheRegisterStillAnswersToTheStock(): void
    {
        $till = new Till(stocks: [new StockRoom(['TEA' => 1])]);

        $this->expectException(OrderLocked::class);

        $till->checkout->ring($till->cart(['TEA' => 2]), $this->open($till), 'ada', $this->at);
    }

    /**
     * Only the stock is let go: a price the customer did not see stays an issue.
     */
    public function testAnyOtherIssueStillRefusesTheSale(): void
    {
        $till = new Till();
        $order = $till->cart(['TEA' => 1]);
        $order->raise(CartIssue::priceChanged(SellableReference::of('product', 'TEA'), Money::of(400, Currency::of('CAD')), Money::of(499, Currency::of('CAD'))));

        try {
            $till->checkout->ringAlreadySold($order, $this->open($till), 'ada', $this->at);
            self::fail('A sale with a changed price was placed.');
        } catch (OrderLocked) {
            self::assertSame([CartIssueKind::PriceChanged], array_map(static fn (CartIssue $issue): CartIssueKind => $issue->kind, $order->issues()));
        }

        self::assertSame([], $till->pos->sales);
    }

    public function testItNeedsACartOfAnOpenSessionThatSellsTheSameWay(): void
    {
        $till = new Till();
        $session = $this->open($till);
        $placed = $till->cart(['TEA' => 1], 'A-1');
        $placed->place($this->at);

        $included = $till->cart(['TEA' => 1], 'A-2');
        $included->changeTaxIncluded(true);

        foreach ([$placed, $included] as $order) {
            try {
                $till->checkout->ringAlreadySold($order, $session, 'ada', $this->at);
                self::fail($order->number);
            } catch (PosRefused $refused) {
                self::assertStringContainsString($order->number, $refused->getMessage());
            }
        }

        $session->close(Money::of(0, Currency::of('CAD')), 'ada', $this->at);
        $this->expectException(PosRefused::class);
        $this->expectExceptionMessageIsOrContains('is closed.');

        $till->checkout->ringAlreadySold($till->cart(['TEA' => 1], 'A-3'), $session, 'ada', $this->at);
    }

    private function open(Till $till): CashSession
    {
        return $till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), $this->at);
    }

    /**
     * Two teas and a mug, 21.98, paid by debit.
     */
    private function import(Till $till, CashSession $session): ImportedSale
    {
        [$imported] = $till->offline->import(OfflineSale::fromArray([
            'id' => 'sale-1', 'session' => $session->id, 'by' => 'ada', 'rung_at' => '2026-11-03T09:30:00-05:00', 'total' => 2_198,
            'lines' => [['type' => 'product', 'id' => 'TEA', 'quantity' => 2], ['type' => 'product', 'id' => 'MUG', 'quantity' => 1]],
            'payments' => [['method' => 'debit', 'amount' => 2_198]],
        ]), $this->at);

        return $imported;
    }
}
