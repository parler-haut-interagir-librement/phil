<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceConsignmentBundle\Application\ConfiguredIssueOrder;
use Phil\CommerceConsignmentBundle\Application\ConsignmentStock;
use Phil\CommerceConsignmentBundle\Domain\Service\Ledger;
use Phil\CommerceConsignmentBundle\Domain\Stock\IssueOrder;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\OwnerQuantity;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\Receipt;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\ReceiptLine;
use Phil\CommerceConsignmentBundle\Infrastructure\Logistics\LogisticsStockMovements;
use Phil\CommerceConsignmentBundle\Infrastructure\Memory\InMemoryLedgerRepository;
use Phil\CommerceConsignmentBundle\Infrastructure\Returns\ReturnsRestocking;
use Phil\CommerceConsignmentBundle\Tests\Unit\Support\Fixtures;
use Phil\CommerceConsignmentBundle\Tests\Unit\Support\LogisticsMemory;
use Phil\CommerceConsignmentBundle\Tests\Unit\Support\ReturnsMemory;
use Phil\CommerceLogisticsBundle\Application\Purchasing;
use Phil\CommerceLogisticsBundle\Application\Stock;
use Phil\CommerceLogisticsBundle\Domain\Exception\StockRefused;
use Phil\CommerceLogisticsBundle\Domain\Model\Location;
use Phil\CommerceLogisticsBundle\Domain\Model\StockMovement;
use Phil\CommerceLogisticsBundle\Domain\Stock\MovementKind;
use Phil\CommerceReturnsBundle\Domain\Exception\ReturnRefused;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLine;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The resellable units of a return back with the owners the ledger sold them from, then on the shelf once: where they
 * left from or at the configured location; nothing for another sellable or a SKU the order never reserved.
 */
#[CoversClass(ReturnsRestocking::class)]
final class ReturnsRestockingTest extends TestCase
{
    private LogisticsMemory $memory;

    private ReturnsMemory $returns;

    private ConsignmentStock $consignment;

    private Stock $stock;

    private string $return;

    #[Override]
    protected function setUp(): void
    {
        $this->memory = new LogisticsMemory();
        $this->memory->addLocation(Location::of(Fixtures::SHELF, 'Store', 10));
        $this->memory->addLocation(Location::of(Fixtures::BACK, 'Back room'));

        $this->stock = new Stock($this->memory, $this->memory);
        $movements = new LogisticsStockMovements($this->stock, $this->memory, new Purchasing($this->memory, $this->memory, $this->stock), $this->memory);
        $this->consignment = new ConsignmentStock(new Ledger(new InMemoryLedgerRepository()), $movements, new ConfiguredIssueOrder(IssueOrder::ConsignedFirst, []));
        $this->consignment->receive(Fixtures::mixedReceipt(), Fixtures::at(9));

        $order = Order::open('A-1', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', Fixtures::BOOK), 'Book', Fixtures::cad(2000), 'goods'), 3, Fixtures::cad(2000));
        $order->place(Fixtures::at(10));

        $this->stock->reserve($order, Fixtures::at(10));
        $this->stock->ship('A-1', Fixtures::at(11));

        $this->returns = new ReturnsMemory();
        $return = ReturnRequest::request('A-1', Currency::of('CAD'), [ReturnLine::of('product:'.Fixtures::BOOK, 3, ReturnReason::ChangedMind, 6_000, 3)], 0, Fixtures::at(12));
        $this->returns->addReturn($return);
        $this->return = $return->id;
    }

    public function testTheUnitsGoBackToTheirOwnersWhereTheyLeftFrom(): void
    {
        $this->consignment->sell('A-1', Fixtures::BOOK, Fixtures::SHELF, 3, Fixtures::cad(2000), Fixtures::at(11));

        $this->restocking()->restock(SellableReference::of('product', Fixtures::BOOK, '0123456789abcdef'), 2, $this->return, Fixtures::at(13));

        self::assertSame([['', 5], [Fixtures::AUTHOR, 4]], $this->split(Fixtures::SHELF));
        self::assertSame([[Fixtures::SHELF, 2, 'A-1']], $this->returned());
        self::assertSame(9, $this->memory->level(Fixtures::BOOK, Fixtures::SHELF)?->onHand());
    }

    public function testTheUnitsGoToTheConfiguredLocation(): void
    {
        $this->consignment->sell('A-1', Fixtures::BOOK, Fixtures::SHELF, 3, Fixtures::cad(2000), Fixtures::at(11));

        $this->restocking(Fixtures::BACK)->restock(SellableReference::of('product', Fixtures::BOOK), 1, $this->return, Fixtures::at(13));

        self::assertSame([[Fixtures::AUTHOR, 1]], $this->split(Fixtures::BACK));
        self::assertSame([[Fixtures::BACK, 1, 'A-1']], $this->returned());
    }

    public function testUnitsTheLedgerNeverSoldOnlyGoBackOnTheShelf(): void
    {
        $this->consignment->sell('A-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::cad(2000), Fixtures::at(11));

        $this->restocking()->restock(SellableReference::of('product', Fixtures::BOOK), 3, $this->return, Fixtures::at(13));

        // The one copy the ledger sold is the author's again; the two shipped before it was installed are only on the
        // shelf, the shop's units the ledger has not adopted.
        self::assertSame([['', 5], [Fixtures::AUTHOR, 5]], $this->split(Fixtures::SHELF));
        self::assertSame([[Fixtures::SHELF, 3, 'A-1']], $this->returned());
    }

    public function testOnceTheUnitsOfOneLocationAreBackTheNextGoBackWhereTheRestLeftFrom(): void
    {
        $this->consignment->receive(Receipt::of('DN-2', Fixtures::BACK, [ReceiptLine::purchased(Fixtures::BOOK, 1, Fixtures::cad(1200))]), Fixtures::at(9));
        $order = Order::open('B-1', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', Fixtures::BOOK), 'Book', Fixtures::cad(2000), 'goods'), 8, Fixtures::cad(2000));
        $order->place(Fixtures::at(10));

        $this->stock->reserve($order, Fixtures::at(10));
        $this->stock->ship('B-1', Fixtures::at(11));

        $return = ReturnRequest::request('B-1', Currency::of('CAD'), [ReturnLine::of('product:'.Fixtures::BOOK, 8, ReturnReason::ChangedMind, 16_000, 8)], 0, Fixtures::at(12));
        $this->returns->addReturn($return);

        // The store gave seven, the back room one: once the store's seven are back, the last goes to the back room.
        $this->restocking()->restock(SellableReference::of('product', Fixtures::BOOK), 7, $return->id, Fixtures::at(13));
        $this->restocking()->restock(SellableReference::of('product', Fixtures::BOOK), 1, $return->id, Fixtures::at(13));

        self::assertSame([[Fixtures::SHELF, 7, 'B-1'], [Fixtures::BACK, 1, 'B-1']], $this->returned());
    }

    public function testOnceEveryUnitIsBackTheStockRefusesMore(): void
    {
        $this->stock->receive('TEA', Fixtures::SHELF, 1, Fixtures::at(9));
        $order = Order::open('C-1', Currency::of('CAD'));

        foreach (['TEA', Fixtures::BOOK] as $sku) {
            $order->add(Sellable::of(SellableReference::of('product', $sku), $sku, Fixtures::cad(2000), 'goods'), 1, Fixtures::cad(2000));
        }

        $order->place(Fixtures::at(10));
        $this->stock->reserve($order, Fixtures::at(10));
        $this->stock->ship('C-1', Fixtures::at(11));

        $return = ReturnRequest::request('C-1', Currency::of('CAD'), [ReturnLine::of('product:'.Fixtures::BOOK, 1, ReturnReason::ChangedMind, 2_000, 1)], 0, Fixtures::at(12));
        $this->returns->addReturn($return);
        $this->restocking()->restock(SellableReference::of('product', Fixtures::BOOK), 1, $return->id, Fixtures::at(13));

        // The book's reservation, second of the order, has no unit out any more: the stock is asked, and refuses.
        $this->expectException(StockRefused::class);
        $this->restocking()->restock(SellableReference::of('product', Fixtures::BOOK), 1, $return->id, Fixtures::at(13));
    }

    public function testAnotherSellableOrAnUntrackedSkuPutsNothingBack(): void
    {
        $movements = \count($this->memory->movements);
        $restocking = $this->restocking(Fixtures::BACK);
        $restocking->restock(SellableReference::of('offer', Fixtures::BOOK), 1, 'nowhere', Fixtures::at(13));
        $restocking->restock(SellableReference::of('product', 'TEA'), 1, $this->return, Fixtures::at(13));
        $this->restocking()->restock(SellableReference::of('product', 'TEA'), 1, $this->return, Fixtures::at(13));

        self::assertCount($movements, $this->memory->movements);
        self::assertSame([['', 5], [Fixtures::AUTHOR, 5]], $this->split(Fixtures::SHELF));
    }

    public function testAnUnknownReturnIsRefused(): void
    {
        $this->expectExceptionObject(ReturnRefused::unknown('nowhere'));

        $this->restocking()->restock(SellableReference::of('product', Fixtures::BOOK), 1, 'nowhere', Fixtures::at(13));
    }

    private function restocking(?string $location = null): ReturnsRestocking
    {
        return new ReturnsRestocking($this->consignment, $this->memory, $this->returns, $location);
    }

    /**
     * @return list<array{string, int}>
     */
    private function split(string $location): array
    {
        return array_map(static fn (OwnerQuantity $split): array => [$split->owner->key(), $split->quantity], $this->consignment->split(Fixtures::BOOK, $location));
    }

    /**
     * @return list<array{string, int, string|null}>
     */
    private function returned(): array
    {
        return array_values(array_map(
            static fn (StockMovement $movement): array => [$movement->location, $movement->onHandChange, $movement->reference],
            array_filter($this->memory->movements, static fn (StockMovement $movement): bool => MovementKind::Returned === $movement->kind),
        ));
    }
}
