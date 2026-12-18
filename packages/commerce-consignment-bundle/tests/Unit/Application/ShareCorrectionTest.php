<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Tests\Unit\Application;

use Phil\CommerceConsignmentBundle\Application\ConsignorAgreements;
use Phil\CommerceConsignmentBundle\Application\ConsignorPayouts;
use Phil\CommerceConsignmentBundle\Application\ConsignorStatements;
use Phil\CommerceConsignmentBundle\Domain\Exception\ConsignmentRefused;
use Phil\CommerceConsignmentBundle\Domain\Model\ConsignorStatement;
use Phil\CommerceConsignmentBundle\Domain\Model\LedgerEntry;
use Phil\CommerceConsignmentBundle\Domain\Service\Ledger;
use Phil\CommerceConsignmentBundle\Domain\Stock\EntryKind;
use Phil\CommerceConsignmentBundle\Domain\Stock\IssueOrder;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\ConsignmentTerms;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\Owner;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\Receipt;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\ReceiptLine;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\SaleLine;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\StatementLine;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\StatementPeriod;
use Phil\CommerceConsignmentBundle\Infrastructure\Memory\InMemoryConsignorRepository;
use Phil\CommerceConsignmentBundle\Infrastructure\Memory\InMemoryLedgerRepository;
use Phil\CommerceConsignmentBundle\Infrastructure\Memory\InMemoryStatementNumbering;
use Phil\CommerceConsignmentBundle\Tests\Unit\Support\Fixtures;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A commission corrected after the consignor was paid: written apart, under the sale's reference, on the next statement.
 */
#[CoversClass(Ledger::class)]
#[CoversClass(ConsignorPayouts::class)]
#[CoversClass(LedgerEntry::class)]
#[CoversClass(ConsignorStatement::class)]
#[CoversClass(ConsignmentRefused::class)]
final class ShareCorrectionTest extends TestCase
{
    private InMemoryLedgerRepository $repository;

    private Ledger $ledger;

    private InMemoryConsignorRepository $consignors;

    private ConsignorPayouts $payouts;

    private ConsignorStatements $statements;

    private Owner $artisan;

    private Currency $cad;

    protected function setUp(): void
    {
        $this->repository = new InMemoryLedgerRepository();
        $this->ledger = new Ledger($this->repository);
        $this->consignors = new InMemoryConsignorRepository();
        $this->payouts = new ConsignorPayouts($this->repository, $this->consignors);
        $this->statements = new ConsignorStatements($this->repository, $this->consignors, new InMemoryStatementNumbering(), new ConsignorAgreements($this->consignors));
        $this->artisan = Owner::consignor('artisan-bo');
        $this->cad = Currency::of('CAD');
    }

    public function testACommissionPaidOutIsCorrectedOnTheNextStatementAndTheFirstStaysAsItWas(): void
    {
        // A mug left on a commission of 30 %, sold 40.00 in October: 28.00 owed to the artisan, 12.00 kept.
        $this->ledger->receive(Fixtures::consigned(1, 'artisan-bo', ConsignmentTerms::commission(300_000), 'CS-1'), Fixtures::utc('2026-10-01 10:00:00'));
        $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::cad(4000), IssueOrder::OldestFirst, Fixtures::utc('2026-10-10 10:00:00'));

        $october = StatementPeriod::of(Fixtures::utc('2026-10-01'), Fixtures::utc('2026-11-01'));
        $first = $this->statements->issue($this->artisan, $this->cad, $october, Fixtures::utc('2026-11-02 09:00:00'));
        $payout = $this->payouts->record('PAY-1', $this->artisan, $first->share(), Fixtures::utc('2026-11-03 09:00:00'), 'transfer', null, Fixtures::utc('2026-11-03 09:00:00'));
        $written = $this->frozen($first);

        // The 12.00 should never have been kept: the whole 40.00 is the artisan's.
        $difference = $this->payouts->correctShare('ORD-1', Fixtures::BOOK, $this->artisan, Fixtures::cad(4000), Fixtures::utc('2026-11-05 10:00:00'));

        self::assertSame(1200, $difference->minorUnits);
        self::assertSame($written, $this->frozen($first));
        self::assertSame([2800, 2800], [$payout->amount()->minorUnits, $this->payouts->balance($this->artisan, $this->cad)->paid->minorUnits]);
        self::assertNull($this->consignors->reversalOf($payout->id));
        self::assertSame(1200, $this->payouts->balance($this->artisan, $this->cad)->balance->minorUnits);

        $again = $this->statements->issue($this->artisan, $this->cad, $october, Fixtures::utc('2026-12-01 09:00:00'));
        self::assertNotSame($first->number, $again->number);
        self::assertSame($written, $this->frozen($again));

        $november = $this->statements->issue($this->artisan, $this->cad, StatementPeriod::of(Fixtures::utc('2026-11-01'), Fixtures::utc('2026-12-01')), Fixtures::utc('2026-12-01 09:00:00'));
        self::assertSame([['ORD-1', Fixtures::BOOK, 'corrected', 0, 0, 1200, -1200]], array_map(static fn (StatementLine $line): array => [$line->reference, $line->sku, $line->kind->value, $line->units, $line->revenue->minorUnits, $line->share->minorUnits, $line->commission->minorUnits], $november->lines()));
        self::assertSame([0, 0, 0, 0], [$november->unitsSold, $november->unitsReturned, $november->unitsBoughtOut, $november->unitsGivenBack]);
        self::assertSame([0, 1200, -1200], [$november->revenue()->minorUnits, $november->share()->minorUnits, $november->commission()->minorUnits]);
    }

    public function testTheCorrectionIsWrittenOnTheSaleAndCountsTheEarlierOnes(): void
    {
        $this->ledger->receive(Fixtures::consigned(3, 'artisan-bo', ConsignmentTerms::commission(300_000), 'CS-1'), Fixtures::at(9));
        $sale = $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 2, Fixtures::cad(4000), IssueOrder::OldestFirst, Fixtures::at(10));
        // A movement without money under the sale's reference: nothing the sale owes.
        $this->ledger->transfer(Fixtures::BOOK, Fixtures::SHELF, Fixtures::BACK, 1, IssueOrder::OldestFirst, Fixtures::at(10, 30), 'ORD-1');

        self::assertSame(-1000, $this->ledger->correctShare('ORD-1', Fixtures::BOOK, $this->artisan, Fixtures::cad(4600), Fixtures::at(11))->minorUnits);

        // A copy brought back to the back room takes half of the correction with it: 23.00 are owed, then 27.00.
        self::assertSame(-2300, $this->ledger->returnSold('ORD-1', Fixtures::BOOK, Fixtures::BACK, 1, Fixtures::at(11, 30))->margin()?->cost->minorUnits);
        self::assertSame(400, $this->ledger->correctShare('ORD-1', Fixtures::BOOK, $this->artisan, Fixtures::cad(2700), Fixtures::at(12))->minorUnits);

        $entries = $this->repository->entriesOf('ORD-1', Fixtures::BOOK);
        self::assertSame(['sold', 'transferred_out', 'transferred_in', 'corrected', 'returned', 'corrected', 'corrected'], array_map(static fn (LedgerEntry $entry): string => $entry->kind->value, $entries));
        $correction = $entries[6];
        self::assertSame([$sale->lines[0]->layer, Fixtures::BOOK, Fixtures::SHELF, 'artisan-bo', EntryKind::Corrected, 0, 'ORD-1'], [$correction->layer, $correction->sku, $correction->location, $correction->owner()->key(), $correction->kind, $correction->quantity, $correction->reference]);
        self::assertSame('2026-11-20 17:00:00', $correction->movedAt()->format('Y-m-d H:i:s'));
        self::assertNull($correction->unitPrice());
        self::assertSame([0, 400], [$correction->margin()?->revenue->minorUnits, $correction->margin()?->cost->minorUnits]);
        self::assertSame(Fixtures::BACK, $entries[5]->location);
        self::assertSame(2700, $this->repository->owedTo('artisan-bo', 'CAD'));
        self::assertSame(2, $this->ledger->sold('ORD-1', Fixtures::BOOK));
        self::assertSame(1, $this->ledger->returnable('ORD-1', Fixtures::BOOK));
        self::assertSame(0, $this->ledger->held(Fixtures::BOOK, Fixtures::SHELF));
    }

    public function testAReturnOfTwoLayersOfOneConsignorSharesTheCorrectionBetweenThem(): void
    {
        $this->ledger->receive(Fixtures::consigned(2, 'artisan-bo', ConsignmentTerms::share(Fixtures::cad(1500)), 'CS-2'), Fixtures::at(9));
        $this->ledger->receive(Fixtures::consigned(2, 'artisan-bo', ConsignmentTerms::share(Fixtures::cad(1500)), 'CS-3'), Fixtures::at(9, 30));
        $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 4, Fixtures::cad(2000), IssueOrder::OldestFirst, Fixtures::at(10));
        $this->ledger->correctShare('ORD-1', Fixtures::BOOK, $this->artisan, Fixtures::cad(6003), Fixtures::at(11));

        $return = $this->ledger->returnSold('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 4, Fixtures::at(12));

        self::assertSame([['artisan-bo', 2, -4000, -3002], ['artisan-bo', 2, -4000, -3001]], $this->lines($return->lines));
        self::assertSame(0, $this->repository->owedTo('artisan-bo', 'CAD'));
    }

    public function testAReturnGivesBackItsPartOfTheCorrection(): void
    {
        // Five copies of the shop's own sold with three left on a share of 15.00; the share is raised by 4.00 in all.
        $this->ledger->receive(Fixtures::purchased(5, 1200), Fixtures::at(8));
        $this->ledger->receive(Fixtures::consigned(3, 'artisan-bo', ConsignmentTerms::share(Fixtures::cad(1500)), 'CS-2'), Fixtures::at(9));
        $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 8, Fixtures::cad(2000), IssueOrder::OwnedFirst, Fixtures::at(10));
        $this->ledger->correctShare('ORD-1', Fixtures::BOOK, $this->artisan, Fixtures::cad(4900), Fixtures::at(11));

        // The units sold last are the artisan's: a third of 4.00 goes back with the first, rounded down.
        $first = $this->ledger->returnSold('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::at(12));
        self::assertSame([['artisan-bo', 1, -2000, -1633]], $this->lines($first->lines));
        self::assertSame(3267, $this->repository->owedTo('artisan-bo', 'CAD'));

        // The other two take the rest of the correction: nothing is left over.
        $second = $this->ledger->returnSold('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 2, Fixtures::at(13));
        self::assertSame([['artisan-bo', 2, -4000, -3267]], $this->lines($second->lines));
        self::assertSame(0, $this->repository->owedTo('artisan-bo', 'CAD'));

        // The shop's own units come back at their cost alone.
        $third = $this->ledger->returnSold('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 2, Fixtures::at(14));
        self::assertSame([['', 2, -4000, -2400]], $this->lines($third->lines));
        self::assertSame(
            ['sold', 'sold', 'corrected', 'returned', 'corrected', 'returned', 'corrected', 'returned'],
            array_map(static fn (LedgerEntry $entry): string => $entry->kind->value, $this->repository->entriesOf('ORD-1', Fixtures::BOOK)),
        );
    }

    public function testAReturnWhosePartRoundsToNothingWritesNoCorrection(): void
    {
        $this->ledger->receive(Fixtures::consigned(3, 'artisan-bo', ConsignmentTerms::share(Fixtures::cad(1500)), 'CS-2'), Fixtures::at(9));
        $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 3, Fixtures::cad(2000), IssueOrder::OldestFirst, Fixtures::at(10));
        $this->ledger->correctShare('ORD-1', Fixtures::BOOK, $this->artisan, Fixtures::cad(4501), Fixtures::at(11));

        $return = $this->ledger->returnSold('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::at(12));

        self::assertSame([['artisan-bo', 1, -2000, -1500]], $this->lines($return->lines));
        self::assertSame(['sold', 'corrected', 'returned'], array_map(static fn (LedgerEntry $entry): string => $entry->kind->value, $this->repository->entriesOf('ORD-1', Fixtures::BOOK)));
        self::assertSame(3001, $this->repository->owedTo('artisan-bo', 'CAD'));
    }

    public function testACorrectionInAnotherCurrencyIsKeptApart(): void
    {
        $usd = Currency::of('USD');
        $this->ledger->receive(Receipt::of('CS-3', Fixtures::SHELF, [ReceiptLine::consigned(Fixtures::BOOK, 1, 'artisan-bo', ConsignmentTerms::share(Money::of(500, $usd)))]), Fixtures::at(9));
        $this->ledger->receive(Fixtures::consigned(1, 'artisan-bo', ConsignmentTerms::share(Fixtures::cad(300)), 'CS-4'), Fixtures::at(9, 30));
        $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Money::of(900, $usd), IssueOrder::OldestFirst, Fixtures::at(10));
        $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::cad(1200), IssueOrder::OldestFirst, Fixtures::at(10, 1));

        self::assertSame(100, $this->ledger->correctShare('ORD-1', Fixtures::BOOK, $this->artisan, Money::of(600, $usd), Fixtures::at(11))->minorUnits);
        self::assertSame(-100, $this->ledger->correctShare('ORD-1', Fixtures::BOOK, $this->artisan, Fixtures::cad(200), Fixtures::at(12))->minorUnits);

        $return = $this->ledger->returnSold('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 2, Fixtures::at(13));
        self::assertSame([['artisan-bo', 1, -1200, -200], ['artisan-bo', 1, -900, -600]], $this->lines($return->lines));
        self::assertSame([0, 0], [$this->repository->owedTo('artisan-bo', 'USD'), $this->repository->owedTo('artisan-bo', 'CAD')]);
    }

    public function testOnlyWhatASaleOwesAConsignorIsCorrected(): void
    {
        $this->ledger->receive(Fixtures::mixedReceipt(), Fixtures::at(9));
        $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::cad(2000), IssueOrder::OwnedFirst, Fixtures::at(10));
        $this->ledger->sell('ORD-2', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::cad(2000), IssueOrder::ConsignedFirst, Fixtures::at(10));

        $author = Owner::consignor(Fixtures::AUTHOR);

        foreach ([
            'the shop' => [static fn (Ledger $ledger): Money => $ledger->correctShare('ORD-1', Fixtures::BOOK, Owner::shop(), Fixtures::cad(100), Fixtures::at(11)), "A commission correction concerns a consignor's units, not the shop's."],
            'a sale of the shop' => [static fn (Ledger $ledger): Money => $ledger->correctShare('ORD-1', Fixtures::BOOK, $author, Fixtures::cad(100), Fixtures::at(11)), 'The sale ORD-1 owes the consignor author-ann nothing for BOOK-1 in CAD: only what a sale owes can be corrected.'],
            'another SKU' => [static fn (Ledger $ledger): Money => $ledger->correctShare('ORD-2', 'PEN', $author, Fixtures::cad(100), Fixtures::at(11)), 'The sale ORD-2 owes the consignor author-ann nothing for PEN in CAD: only what a sale owes can be corrected.'],
            'another consignor' => [static fn (Ledger $ledger): Money => $ledger->correctShare('ORD-2', Fixtures::BOOK, Owner::consignor('bo'), Fixtures::cad(100), Fixtures::at(11)), 'The sale ORD-2 owes the consignor bo nothing for BOOK-1 in CAD: only what a sale owes can be corrected.'],
            'another currency' => [static fn (Ledger $ledger): Money => $ledger->correctShare('ORD-2', Fixtures::BOOK, $author, Money::of(100, Currency::of('USD')), Fixtures::at(11)), 'The sale ORD-2 owes the consignor author-ann nothing for BOOK-1 in USD: only what a sale owes can be corrected.'],
            'the same share' => [static fn (Ledger $ledger): Money => $ledger->correctShare('ORD-2', Fixtures::BOOK, $author, Fixtures::cad(1500), Fixtures::at(11)), 'The sale ORD-2 of BOOK-1 owes 15.00 already: a correction changes what is owed.'],
        ] as $case => [$correct, $message]) {
            try {
                $correct($this->ledger);
                self::fail($case);
            } catch (ConsignmentRefused $refused) {
                self::assertSame($message, $refused->getMessage(), $case);
            }
        }

        self::assertCount(1, $this->repository->entriesOf('ORD-2', Fixtures::BOOK));
        self::assertSame(-1500, $this->ledger->correctShare('ORD-2', Fixtures::BOOK, $author, Fixtures::cad(0), Fixtures::at(11))->minorUnits);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs("A consignor's share is zero or more; -0.01 is not.");

        $this->ledger->correctShare('ORD-2', Fixtures::BOOK, $author, Fixtures::cad(-1), Fixtures::at(12));
    }

    /**
     * @param list<SaleLine> $lines
     *
     * @return list<array{string, int, int, int}>
     */
    private function lines(array $lines): array
    {
        return array_map(static fn (SaleLine $line): array => [$line->owner->key(), $line->quantity, $line->margin->revenue->minorUnits, $line->margin->cost->minorUnits], $lines);
    }

    /**
     * @return array{list<array<string, int|string|null>>, list<int>}
     */
    private function frozen(ConsignorStatement $statement): array
    {
        return [
            array_map(static fn (StatementLine $line): array => $line->toArray(), $statement->lines()),
            [$statement->revenue()->minorUnits, $statement->share()->minorUnits, $statement->commission()->minorUnits, $statement->unitsSold],
        ];
    }
}
