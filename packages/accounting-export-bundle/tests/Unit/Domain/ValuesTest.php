<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\AccountingExportBundle\Domain\ActivityKind;
use Phil\AccountingExportBundle\Domain\Exception\AccountingExportExceptionInterface;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Account;
use Phil\AccountingExportBundle\Domain\ValueObject\Activity;
use Phil\AccountingExportBundle\Domain\ValueObject\ChartOfAccounts;
use Phil\AccountingExportBundle\Domain\ValueObject\JournalEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;
use Phil\AccountingExportBundle\Domain\ValueObject\Posting;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Account::class)]
#[CoversClass(Activity::class)]
#[CoversClass(ChartOfAccounts::class)]
#[CoversClass(JournalEntry::class)]
#[CoversClass(Payout::class)]
#[CoversClass(Posting::class)]
#[CoversClass(InvalidEntry::class)]
final class ValuesTest extends TestCase
{
    #[TestWith(['4000'])]
    #[TestWith(['Income:Sales'])]
    #[TestWith(['Liabilities:Taxes:QST-2026'])]
    #[TestWith(['A'])]
    public function testAnAccount(string $name): void
    {
        $account = Account::of($name);

        self::assertSame($name, $account->name);
        self::assertSame($name, (string) $account);
        self::assertSame(explode(':', $name)[0], $account->root());
        self::assertTrue($account->equals(Account::of($name)));
        self::assertFalse($account->equals(Account::of('Other')));
    }

    #[TestWith([''])]
    #[TestWith(['income:Sales'])]
    #[TestWith(['Income:sales'])]
    #[TestWith(['Income::Sales'])]
    #[TestWith(['Income:'])]
    #[TestWith(['Income Sales'])]
    #[TestWith(['=SUM(A1)'])]
    #[TestWith(["Income\n"])]
    #[TestWith(['-Income'])]
    public function testAnAccountIsRefused(string $name): void
    {
        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs(\sprintf('"%s" is not an account: segments separated by ":", each a capital letter or a digit followed by letters, digits or "-", 200 characters at most.', $name));

        Account::of($name);
    }

    public function testAnAccountOfUpTo200Characters(): void
    {
        self::assertSame(200, \strlen(Account::of(str_repeat('A', 200))->name));

        $this->expectException(InvalidEntry::class);
        Account::of(str_repeat('A', 201));
    }

    public function testAChartOfAccounts(): void
    {
        $chart = ChartOfAccounts::of('Assets:Bank', 'Income:Sales', 'Expenses:Fees', 'Liabilities:GiftCards', 'Assets:Suspense', ['GST' => 'Liabilities:GST', 'QST' => '2320']);

        self::assertSame('Assets:Bank', $chart->bank->name);
        self::assertSame('Income:Sales', $chart->sales->name);
        self::assertSame('Income:Sales', $chart->refunds->name, 'The sales account takes the refunds by default.');
        self::assertSame('Expenses:Fees', $chart->fees->name);
        self::assertSame('Liabilities:GiftCards', $chart->giftCards->name);
        self::assertSame('Assets:Suspense', $chart->difference->name);
        self::assertSame('2320', $chart->tax('QST')->name);
        self::assertSame(['GST', 'QST'], array_keys($chart->taxes));
        self::assertSame('Income:Refunds', ChartOfAccounts::of('A', 'B', 'C', 'D', 'E', refunds: 'Income:Refunds')->refunds->name);

        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('No account receives the tax "HST": add it to the chart of accounts.');

        $chart->tax('HST');
    }

    #[TestWith(['gst'])]
    #[TestWith(['1GST'])]
    #[TestWith(['GST '])]
    #[TestWith(["GST\n"])]
    public function testATaxCodeOfTheChartIsRefused(string $code): void
    {
        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs(\sprintf('"%s" is not a tax rate code.', $code));

        ChartOfAccounts::of('A', 'B', 'C', 'D', 'E', [$code => 'F']);
    }

    public function testActivities(): void
    {
        $cad = Currency::of('CAD');
        $sale = Activity::sale('R-1', Money::of(10_000, $cad), ['GST' => Money::of(500, $cad), 'QST' => Money::of(998, $cad)]);

        self::assertSame(ActivityKind::Sale, $sale->kind);
        self::assertSame('R-1', $sale->reference);
        self::assertSame(11_498, $sale->gross()->minorUnits);
        self::assertSame('CAD', $sale->currency()->code);
        self::assertSame(ActivityKind::Refund, Activity::refund('CN-1', Money::of(100, $cad))->kind);
        self::assertSame(ActivityKind::Fee, Activity::fee('fee-1', Money::of(30, $cad))->kind);
        self::assertSame(ActivityKind::GiftCardSold, Activity::giftCardSold('GC-1', Money::of(2_500, $cad))->kind);
        self::assertSame([], Activity::fee('fee-1', Money::of(30, $cad))->taxes);
        self::assertSame(0, Activity::sale('R-2', Money::zero($cad))->gross()->minorUnits);
    }

    public function testAnActivityIsRefused(): void
    {
        $cad = Currency::of('CAD');
        $cases = [
            'A reference with a space' => [static fn (): Activity => Activity::sale('R 1', Money::of(1, $cad)), 'An activity reference is 1 to 64 visible ASCII characters.'],
            'A reference too long' => [static fn (): Activity => Activity::sale(str_repeat('R', 65), Money::of(1, $cad)), 'An activity reference is 1 to 64 visible ASCII characters.'],
            'A negative amount' => [static fn (): Activity => Activity::fee('F-1', Money::of(-1, $cad)), 'The amounts of the activity "F-1" are zero or above, in one currency.'],
            'A negative tax' => [static fn (): Activity => Activity::sale('R-1', Money::of(1, $cad), ['GST' => Money::of(-1, $cad)]), 'The amounts of the activity "R-1" are zero or above, in one currency.'],
            'A tax in another currency' => [static fn (): Activity => Activity::sale('R-1', Money::of(1, $cad), ['GST' => Money::of(1, Currency::of('USD'))]), 'The amounts of the activity "R-1" are zero or above, in one currency.'],
            'A reference that ends a line' => [static fn (): Activity => Activity::sale("R-1\n", Money::of(1, $cad)), 'An activity reference is 1 to 64 visible ASCII characters.'],
            'A tax code' => [static fn (): Activity => Activity::sale('R-1', Money::of(1, $cad), ['gst' => Money::of(1, $cad)]), '"gst" is not a tax rate code.'],
            'A tax code after a digit' => [static fn (): Activity => Activity::sale('R-1', Money::of(1, $cad), ['1GST' => Money::of(1, $cad)]), '"1GST" is not a tax rate code.'],
            'A tax code before a small letter' => [static fn (): Activity => Activity::sale('R-1', Money::of(1, $cad), ['GSTx' => Money::of(1, $cad)]), '"GSTx" is not a tax rate code.'],
            'A tax code that ends a line' => [static fn (): Activity => Activity::sale('R-1', Money::of(1, $cad), ["GST\n" => Money::of(1, $cad)]), "\"GST\n\" is not a tax rate code."],
        ];

        foreach ($cases as $case => [$build, $message]) {
            try {
                $build();
                self::fail($case.' was taken.');
            } catch (InvalidEntry $exception) {
                self::assertSame($message, $exception->getMessage(), $case);
            }
        }

        self::assertSame(64, \strlen(Activity::sale(str_repeat('R', 64), Money::of(1, $cad))->reference));
    }

    public function testAPayoutAddsUpItsActivity(): void
    {
        $cad = Currency::of('CAD');
        $payout = Payout::of('po_1', new DateTimeImmutable('2026-12-01'), Money::of(13_000, $cad), [
            Activity::sale('R-1', Money::of(10_000, $cad), ['GST' => Money::of(500, $cad)]),
            Activity::giftCardSold('GC-1', Money::of(2_500, $cad)),
            Activity::refund('CN-1', Money::of(1_000, $cad), ['GST' => Money::of(50, $cad)]),
            Activity::fee('fee-1', Money::of(320, $cad)),
        ]);

        self::assertSame('po_1', $payout->reference);
        self::assertSame('2026-12-01', $payout->depositedOn->format('Y-m-d'));
        self::assertSame(13_000, $payout->deposited->minorUnits);
        self::assertCount(4, $payout->activities);
        self::assertSame(10_500 + 2_500 - 1_050 - 320, $payout->expected()->minorUnits);
        self::assertSame(0, Payout::of('po_2', new DateTimeImmutable(), Money::zero($cad), [])->expected()->minorUnits);
    }

    public function testAPayoutIsRefused(): void
    {
        $cad = Currency::of('CAD');

        try {
            Payout::of('po 1', new DateTimeImmutable(), Money::zero($cad), []);
            self::fail('A reference with a space was taken.');
        } catch (InvalidEntry $invalidEntry) {
            self::assertSame('A payout reference is 1 to 64 visible ASCII characters.', $invalidEntry->getMessage());
        }

        try {
            Payout::of("po_1\n", new DateTimeImmutable(), Money::zero($cad), []);
            self::fail('A reference that ends a line was taken.');
        } catch (InvalidEntry $invalidEntry) {
            self::assertSame('A payout reference is 1 to 64 visible ASCII characters.', $invalidEntry->getMessage());
        }

        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('The payout "po_1" is in CAD: the activity "R-1" in USD does not belong to it.');

        Payout::of('po_1', new DateTimeImmutable(), Money::zero($cad), [Activity::sale('R-1', Money::of(1, Currency::of('USD')))]);
    }

    public function testAPayoutSettlesUpTo100000Activities(): void
    {
        $fee = Activity::fee('F', Money::of(1, Currency::of('CAD')));

        self::assertCount(Payout::MAX_ACTIVITIES, Payout::of('po_1', new DateTimeImmutable(), Money::zero(Currency::of('CAD')), array_fill(0, Payout::MAX_ACTIVITIES, $fee))->activities);

        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('A payout settles up to 100000 activities.');

        Payout::of('po_1', new DateTimeImmutable(), Money::zero(Currency::of('CAD')), array_fill(0, Payout::MAX_ACTIVITIES + 1, $fee));
    }

    public function testABalancedEntry(): void
    {
        $entry = JournalEntry::of(new DateTimeImmutable('2026-12-01'), 'po_1', 'Payout po_1', [
            $this->posting('Assets:Bank', 1_000),
            $this->posting('Expenses:Fees', 50),
            $this->posting('Income:Sales', -1_050),
        ]);

        self::assertSame('po_1', $entry->reference);
        self::assertSame('Payout po_1', $entry->narration);
        self::assertCount(3, $entry->postings);
        self::assertSame(1_050, $entry->total()->minorUnits);
        self::assertTrue($entry->postings[0]->isDebit());
        self::assertFalse($entry->postings[2]->isDebit());
    }

    public function testAnEntryIsRefused(): void
    {
        $cases = [
            'One posting' => [[$this->posting('A', 1)], 'The entry "e" has two postings or more.'],
            'A posting at zero' => [[$this->posting('A', 0), $this->posting('B', 0)], 'The entry "e" has no posting at zero.'],
            'Two currencies' => [[$this->posting('A', 1), new Posting(Account::of('B'), Money::of(-1, Currency::of('USD')))], 'The entry "e" is in one currency.'],
            'Unbalanced' => [[$this->posting('A', 1_000), $this->posting('B', -995)], 'The entry "e" is off by 0.05: its debits and credits differ.'],
        ];

        foreach ($cases as $case => [$postings, $message]) {
            try {
                JournalEntry::of(new DateTimeImmutable(), 'e', 'Narration', $postings);
                self::fail($case.' was taken.');
            } catch (InvalidEntry $exception) {
                self::assertSame($message, $exception->getMessage(), $case);
            }
        }
    }

    #[TestWith([''])]
    #[TestWith(["Line\nbreak"])]
    #[TestWith(["Line\n"])]
    #[TestWith(["\xFF"])]
    public function testANarrationIsRefused(string $narration): void
    {
        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('A narration holds 1 to 500 characters, without control characters.');

        JournalEntry::of(new DateTimeImmutable(), 'e', $narration, [$this->posting('A', 1), $this->posting('B', -1)]);
    }

    #[TestWith([''])]
    #[TestWith(["po_1\n"])]
    #[TestWith(["po\t1"])]
    #[TestWith(["\xFF"])]
    public function testAReferenceIsRefused(string $reference): void
    {
        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('The reference of an entry holds 1 character or more, without control characters.');

        JournalEntry::of(new DateTimeImmutable(), $reference, 'Narration', [$this->posting('A', 1), $this->posting('B', -1)]);
    }

    public function testANarrationOfUpTo500Characters(): void
    {
        self::assertSame(500, mb_strlen(JournalEntry::of(new DateTimeImmutable(), 'e', str_repeat('é', 500), [$this->posting('A', 1), $this->posting('B', -1)])->narration));

        $this->expectException(InvalidEntry::class);
        JournalEntry::of(new DateTimeImmutable(), 'e', str_repeat('é', 501), [$this->posting('A', 1), $this->posting('B', -1)]);
    }

    public function testTheExceptions(): void
    {
        self::assertInstanceOf(AccountingExportExceptionInterface::class, InvalidEntry::because('x'));
        self::assertSame('x', InvalidEntry::because('x')->getMessage());
    }

    private function posting(string $account, int $cents): Posting
    {
        return new Posting(Account::of($account), Money::of($cents, Currency::of('CAD')));
    }
}
