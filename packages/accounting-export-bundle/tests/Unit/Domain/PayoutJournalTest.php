<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\AccountingExportBundle\Domain\Service\PayoutJournal;
use Phil\AccountingExportBundle\Domain\ValueObject\Activity;
use Phil\AccountingExportBundle\Domain\ValueObject\ChartOfAccounts;
use Phil\AccountingExportBundle\Domain\ValueObject\JournalEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;
use Phil\AccountingExportBundle\Domain\ValueObject\Posting;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PayoutJournal::class)]
final class PayoutJournalTest extends TestCase
{
    public function testAPayoutIsOneBalancedEntry(): void
    {
        $entry = new PayoutJournal()->entryFor($this->payout(13_630), $this->chart(refunds: 'Income:Refunds'));

        self::assertSame('2026-12-01', $entry->date->format('Y-m-d'));
        self::assertSame('po_1', $entry->reference);
        self::assertSame('Payout po_1', $entry->narration);
        self::assertSame('Assets:Bank', $entry->postings[0]->account->name, 'The postings are a list.');
        self::assertSame([
            'Assets:Bank' => 13_630,
            'Income:Sales' => -20_000,
            'Income:Refunds' => 1_000,
            'Liabilities:GST' => -950,
            'Liabilities:QST' => -1_895,
            'Expenses:Fees' => 715,
            'Liabilities:GiftCards' => -2_500,
            'Assets:Suspense' => 10_000,
        ], $this->postings($entry));
    }

    public function testADepositThatMatchesItsActivityLeavesNoDifference(): void
    {
        $expected = $this->payout(0)->expected()->minorUnits;
        $entry = new PayoutJournal()->entryFor($this->payout($expected), $this->chart());

        self::assertArrayNotHasKey('Assets:Suspense', $this->postings($entry));
        self::assertSame(-19_000, $this->postings($entry)['Income:Sales'], 'The refunds net the sales on one account by default.');
        self::assertSame(23_630, $this->postings($entry)['Assets:Bank']);
    }

    public function testAPostingAtZeroIsLeftOut(): void
    {
        $cad = Currency::of('CAD');
        $payout = Payout::of('po_2', new DateTimeImmutable('2026-12-02'), Money::of(1_000, $cad), [
            Activity::sale('R-1', Money::of(1_000, $cad), ['GST' => Money::of(50, $cad)]),
            Activity::refund('CN-1', Money::of(0, $cad), ['GST' => Money::of(50, $cad)]),
        ]);

        self::assertSame(['Assets:Bank' => 1_000, 'Income:Sales' => -1_000], $this->postings(new PayoutJournal()->entryFor($payout, $this->chart())));
    }

    public function testATaxWithoutItsAccountIsRefused(): void
    {
        $cad = Currency::of('CAD');
        $payout = Payout::of('po_3', new DateTimeImmutable(), Money::of(1_050, $cad), [Activity::sale('R-1', Money::of(1_000, $cad), ['HST' => Money::of(50, $cad)])]);

        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('No account receives the tax "HST": add it to the chart of accounts.');

        new PayoutJournal()->entryFor($payout, $this->chart());
    }

    /**
     * Two sales, a refund, two fees and a gift card: 200.00 sold, 10.00 refunded, with their GST and QST.
     */
    private function payout(int $deposited): Payout
    {
        $cad = Currency::of('CAD');

        return Payout::of('po_1', new DateTimeImmutable('2026-12-01'), Money::of($deposited, $cad), [
            Activity::sale('R-1', Money::of(10_000, $cad), ['GST' => Money::of(500, $cad), 'QST' => Money::of(998, $cad)]),
            Activity::sale('R-2', Money::of(10_000, $cad), ['GST' => Money::of(500, $cad), 'QST' => Money::of(997, $cad)]),
            Activity::refund('CN-1', Money::of(1_000, $cad), ['GST' => Money::of(50, $cad), 'QST' => Money::of(100, $cad)]),
            Activity::fee('fee-1', Money::of(365, $cad)),
            Activity::fee('fee-2', Money::of(350, $cad)),
            Activity::giftCardSold('GC-1', Money::of(2_500, $cad)),
        ]);
    }

    private function chart(?string $refunds = null): ChartOfAccounts
    {
        return ChartOfAccounts::of('Assets:Bank', 'Income:Sales', 'Expenses:Fees', 'Liabilities:GiftCards', 'Assets:Suspense', ['GST' => 'Liabilities:GST', 'QST' => 'Liabilities:QST'], $refunds);
    }

    /**
     * @return array<string, int>
     */
    private function postings(JournalEntry $entry): array
    {
        $postings = [];

        foreach ($entry->postings as $posting) {
            self::assertInstanceOf(Posting::class, $posting);
            $postings[$posting->account->name] = $posting->amount->minorUnits;
        }

        self::assertCount(\count($entry->postings), $postings, 'One posting per account.');

        return $postings;
    }
}
