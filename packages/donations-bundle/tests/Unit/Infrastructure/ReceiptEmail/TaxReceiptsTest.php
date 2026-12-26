<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure\ReceiptEmail;

use DateTimeImmutable;
use Override;
use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Application\Message\IssueTaxReceipt;
use Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Infrastructure\Console\TaxReceiptsCommand;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\Charity;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueTaxReceiptHandler;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueYearlyTaxReceiptHandler;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptIssuer;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptRecipients;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\YearlyTaxReceipts;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\DonationsBundle\Tests\Unit\Fixture\Donors;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\DonationsBundle\Tests\Unit\Fixture\ReceiptBook;
use Phil\DonationsBundle\Tests\Unit\Fixture\RecordingBus;
use Phil\ReceiptEmail\Application\DonationReceipts;
use Phil\ReceiptEmail\Application\Recipient;
use Phil\ReceiptEmail\Domain\Donation\GiftKind;
use Phil\ReceiptEmail\Domain\ValueObject\DonationReceipt;
use Phil\ReceiptEmail\Infrastructure\Messenger\SendDonationReceipt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Mime\Address;

#[CoversClass(IssueTaxReceiptHandler::class)]
#[CoversClass(IssueYearlyTaxReceiptHandler::class)]
#[CoversClass(IssueYearlyTaxReceipt::class)]
#[CoversClass(TaxReceiptIssuer::class)]
#[CoversClass(TaxReceiptRecipients::class)]
#[CoversClass(TaxReceiptsCommand::class)]
#[CoversClass(YearlyTaxReceipts::class)]
#[CoversClass(Charity::class)]
final class TaxReceiptsTest extends TestCase
{
    use AssertsRefusal;

    private InMemoryDonations $donations;

    private Donors $donors;

    private ReceiptBook $book;

    private RecordingBus $bus;

    #[Override]
    protected function setUp(): void
    {
        $this->donations = new InMemoryDonations();
        $this->donors = new Donors();
        $this->book = new ReceiptBook();
        $this->bus = new RecordingBus();
    }

    /**
     * 31 December at 23:00 in Toronto is already the next year in UTC.
     */
    public function testAReceiptStatesTheGift(): void
    {
        $gift = Gifts::gift(at: '2027-01-01T04:00:00Z');
        $gift->refund(Gifts::money(500));

        $this->donations->add($gift);
        $this->issue('A-1#1');

        $receipt = $this->receipt('2026-1');
        $stated = $receipt->donation;
        self::assertSame(['Relief Fund', ['1 Charity Lane'], '123456789 RR 0001', 'Montréal', 'Grace Hopper'], [$stated->charity->name, $stated->charity->address, $stated->registrationNumber, $stated->issuedIn, $stated->signatory]);
        self::assertSame(['Ada Lovelace', ['12 Main Street', 'Montréal QC  H2X 1Y4']], [$stated->donor->name, $stated->donor->address]);
        self::assertInstanceOf(DateTimeImmutable::class, $stated->received);
        self::assertSame('2026-12-31 23:00 America/Toronto', $stated->received->format('Y-m-d H:i e'));
        self::assertSame([GiftKind::Cash, 2_000, 0], [$stated->kind, $stated->amount->minorUnits, $stated->advantage->minorUnits]);
        self::assertSame('2027-02-01 05:00 America/Toronto', $receipt->issuedAt->format('Y-m-d H:i e'));
        self::assertSame('2026-1', $this->donations->find('A-1#1')?->taxReceipt());
        self::assertEquals([new SendDonationReceipt('2026-1', false)], $this->bus->messages);
    }

    public function testAMessageTriedAgainSendsTheSameReceipt(): void
    {
        $this->donations->add(Gifts::gift());
        $this->issue('A-1#1', attachPdf: true);
        $this->issue('A-1#1', attachPdf: true);

        self::assertCount(1, $this->book->receipts);
        self::assertEquals([new SendDonationReceipt('2026-1', true), new SendDonationReceipt('2026-1', true)], $this->bus->messages);

        $this->donations->change('A-1#1', static function (Donation $donation): void {
            $donation->refund($donation->amount);
        });
        $this->issue('A-1#1');
        self::assertCount(2, $this->bus->messages, 'Nothing is sent for a gift refunded in full since.');
    }

    public function testNoReceiptForAGiftRefundedOrOfAnotherFund(): void
    {
        $refunded = Gifts::gift();
        $refunded->refund($refunded->amount);

        $this->donations->add($refunded);
        $this->donations->add(Gifts::gift('A-2', fund: 'drive'));
        $this->issue('A-1#1');
        $this->issue('A-2#1', ['general']);

        self::assertSame([], $this->book->receipts);
        self::assertSame([], $this->bus->messages);

        $this->issue('A-2#1', ['general', 'drive']);
        self::assertCount(1, $this->book->receipts);
    }

    #[DataProvider('incomplete')]
    public function testADonorWithoutANameOrAnAddressGoesToTheFailures(?Donor $donor): void
    {
        $this->donations->add(Gifts::gift());
        $this->donors->donor = $donor;

        try {
            $this->issue('A-1#1');
            self::fail('A receipt was issued.');
        } catch (UnrecoverableMessageHandlingException $unrecoverableMessageHandlingException) {
            self::assertSame('The donation A-1#1 has no tax receipt: its donor has no name or no postal address.', $unrecoverableMessageHandlingException->getMessage());
        }

        self::assertSame([], $this->book->receipts);
        self::assertNull($this->donations->find('A-1#1')?->taxReceipt());
    }

    /**
     * @return iterable<string, array{?Donor}>
     */
    public static function incomplete(): iterable
    {
        yield 'nobody' => [null];
        yield 'no name' => [new Donor('ada@example.org', address: ['12 Main Street'])];
        yield 'no address' => [new Donor('ada@example.org', 'Ada')];
    }

    public function testAFailureAfterTheNumberLeavesTheGiftUnmarked(): void
    {
        $this->donations->add(Gifts::gift());
        $this->book->isFull = true;

        try {
            $this->issue('A-1#1');
            self::fail('The failure was kept.');
        } catch (RuntimeException) {
            self::assertNull($this->donations->find('A-1#1')?->taxReceipt());
            self::assertSame([], $this->bus->messages);
        }
    }

    public function testAGiftNotStored(): void
    {
        self::assertRefused(fn () => $this->issue('A-1#1'), 'The donation A-1#1 is not stored yet.');
        self::assertRefused(fn () => $this->yearly()(new IssueYearlyTaxReceipt('A-1#1')), 'The donation A-1#1 is not stored.');
    }

    public function testOneReceiptForTheYearOfADonor(): void
    {
        $this->year();
        $this->yearly(['general'])(new IssueYearlyTaxReceipt('A-1#1'));

        self::assertCount(1, $this->book->receipts);
        $stated = $this->receipt('2026-1')->donation;
        self::assertSame([2026, 4_500, 'Ada Lovelace'], [$stated->received, $stated->amount->minorUnits, $stated->donor->name]);
        self::assertSame(['A-1#1', 'A-3#1'], $this->covered('2026-1'));
        self::assertEquals([new SendDonationReceipt('2026-1', false)], $this->bus->messages);

        $this->yearly(['general'], true)(new IssueYearlyTaxReceipt('A-3#1'));
        self::assertCount(1, $this->book->receipts);
        self::assertEquals(new SendDonationReceipt('2026-1', true), $this->bus->messages[1]);
    }

    public function testAGiftRecordedLateHasAReceiptOfItsOwn(): void
    {
        $this->year();
        $this->yearly(['general'])(new IssueYearlyTaxReceipt('A-1#1'));
        $this->donations->add(Gifts::gift('B-1', 100, at: '2026-06-01'));
        $this->yearly(['general'])(new IssueYearlyTaxReceipt('B-1#1'));

        self::assertSame(100, $this->receipt('2026-2')->donation->amount->minorUnits);
        self::assertSame(['B-1#1'], $this->covered('2026-2'));
    }

    public function testAGuestsGiftHasItsOwnReceipt(): void
    {
        $this->donations->add(Gifts::gift('A-1', customer: null));
        $this->donations->add(Gifts::gift('A-2', customer: null));
        $this->yearly()(new IssueYearlyTaxReceipt('A-1#1'));

        self::assertSame(['A-1#1'], $this->covered('2026-1'));
    }

    public function testNothingDueInTheYear(): void
    {
        $this->donations->add(Gifts::gift(fund: 'drive'));
        $this->yearly(['general'])(new IssueYearlyTaxReceipt('A-1#1'));

        self::assertSame([], $this->book->receipts);
        self::assertSame([], $this->bus->messages);
    }

    public function testTheYearIsAskedForOncePerDonorAndCurrency(): void
    {
        $this->year();
        $this->donations->add(Gifts::gift('C-1', customer: 'customer-2', at: '2026-03-01'));
        $this->donations->add(Gifts::gift('D-1', customer: null, at: '2026-04-01'));
        $this->donations->add(Gifts::gift('D-2', customer: null, at: '2026-04-02'));

        self::assertSame(5, $this->receipts(['general'])->ask(2026));
        self::assertEquals(array_map(static fn (string $order): IssueYearlyTaxReceipt => new IssueYearlyTaxReceipt($order.'#1'), ['D-1', 'D-2', 'A-1', 'C-1', 'A-5']), $this->bus->messages);
    }

    public function testAYearNotOverIsRefused(): void
    {
        self::assertSame(2026, $this->receipts()->lastYear());
        self::assertRefused(fn (): int => $this->receipts()->ask(2027), 'The tax receipts of a year are issued once it is over, from 1900 to 2026; 2027 is not.');
        self::assertRefused(fn (): int => $this->receipts()->ask(1899), '1899 is not.');
        self::assertSame(0, $this->receipts()->ask(1900));
        self::assertSame(2025, $this->receipts(now: '2027-01-01T04:59:59Z')->lastYear(), 'In Toronto, the year is not over.');
    }

    public function testTheCommand(): void
    {
        $this->year();
        $tester = new CommandTester($this->command());

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('2 tax receipts asked for, for the gifts of 2026.', $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['year' => '2025']));
        self::assertStringContainsString('1 tax receipts asked for, for the gifts of 2025.', $tester->getDisplay());
        self::assertSame(Command::INVALID, $tester->execute(['year' => '2027']));
        self::assertStringContainsString('once it is over', $tester->getDisplay());
    }

    public function testWhoReceivesTheReceipt(): void
    {
        $this->donations->add(Gifts::gift());
        $this->issue('A-1#1');
        $receipt = $this->receipt('2026-1');

        self::assertEquals(new Recipient(new Address('ada@example.org', 'Ada Lovelace'), 'en'), $this->recipients()->recipientOf($receipt));
        $this->donors->donor = new Donor('ada@example.org', locale: 'fr');
        self::assertSame('fr', $this->recipients()->recipientOf($receipt)?->locale);
        $this->donors->donor = new Donor('ada@example.org');
        self::assertEquals(new Recipient(new Address('ada@example.org'), 'fr'), $this->recipients('fr')->recipientOf($receipt));
        self::assertEquals(new Recipient(new Address('ada@example.org'), 'en'), new TaxReceiptRecipients($this->donations, $this->donors)->recipientOf($receipt));
        $this->donors->donor = new Donor(name: 'Ada');
        self::assertNull($this->recipients()->recipientOf($receipt));
        $this->donors->donor = new Donor('ada@example.org');
        self::assertNull($this->recipients()->recipientOf(DonationReceipt::of('2026-9', $receipt->issuedAt, $receipt->donation)));
    }

    /**
     * The gifts of customer-1: two of 2026, and others that are not of the same receipt.
     */
    private function year(): void
    {
        $refunded = Gifts::gift('A-3', at: '2026-12-31T23:00:00-05:00');
        $refunded->refund(Gifts::money(500));

        foreach ([
            Gifts::gift('A-1', at: '2026-01-01T00:00:00-05:00'),
            $refunded,
            Gifts::gift('A-2', at: '2025-12-31T23:59:59-05:00'),
            Gifts::gift('A-4', at: '2027-01-01T00:00:00-05:00'),
            Gifts::gift('A-5', at: '2026-05-01', currency: 'USD'),
            Gifts::gift('A-6', at: '2026-02-01', fund: 'drive'),
        ] as $gift) {
            $this->donations->add($gift);
        }
    }

    /**
     * @param list<string> $funds
     */
    private function issue(string $donation, array $funds = [], bool $attachPdf = false): void
    {
        $handler = $attachPdf ? new IssueTaxReceiptHandler($this->donations, $this->issuer($funds), $this->bus, true) : new IssueTaxReceiptHandler($this->donations, $this->issuer($funds), $this->bus);
        $handler(new IssueTaxReceipt($donation));
    }

    /**
     * @param list<string> $funds
     */
    private function yearly(array $funds = [], ?bool $attachPdf = null): IssueYearlyTaxReceiptHandler
    {
        return null === $attachPdf ? new IssueYearlyTaxReceiptHandler($this->donations, $this->issuer($funds), $this->bus) : new IssueYearlyTaxReceiptHandler($this->donations, $this->issuer($funds), $this->bus, $attachPdf);
    }

    /**
     * @param list<string> $funds
     */
    private function receipts(array $funds = [], string $now = '2027-02-01T10:00:00Z'): YearlyTaxReceipts
    {
        return new YearlyTaxReceipts($this->donations, $this->issuer($funds), $this->charity(), $this->bus, new MockClock($now));
    }

    /**
     * @param list<string> $funds
     */
    private function issuer(array $funds): TaxReceiptIssuer
    {
        $receipts = new DonationReceipts($this->book, $this->book);

        return [] === $funds
            ? new TaxReceiptIssuer($this->donors, $receipts, $this->charity(), new MockClock('2027-02-01T10:00:00Z'))
            : new TaxReceiptIssuer($this->donors, $receipts, $this->charity(), new MockClock('2027-02-01T10:00:00Z'), $funds);
    }

    private function charity(): Charity
    {
        return new Charity('Relief Fund', ['1 Charity Lane'], '123456789 RR 0001', 'Montréal', 'Grace Hopper', 'America/Toronto');
    }

    private function command(): Command
    {
        $command = new Command('phil:donations:tax-receipts');
        $command->setCode(new TaxReceiptsCommand($this->receipts(['general'])));

        return $command;
    }

    private function recipients(string $locale = 'en'): TaxReceiptRecipients
    {
        return new TaxReceiptRecipients($this->donations, $this->donors, $locale);
    }

    private function receipt(string $serialNumber): DonationReceipt
    {
        return $this->book->find($serialNumber) ?? self::fail('No receipt has the number '.$serialNumber.'.');
    }

    /**
     * @return list<string>
     */
    private function covered(string $serialNumber): array
    {
        $covered = [];

        foreach (['A-1#1', 'A-2#1', 'A-3#1', 'A-4#1', 'A-5#1', 'A-6#1', 'B-1#1'] as $id) {
            if ($this->donations->find($id)?->taxReceipt() === $serialNumber) {
                $covered[] = $id;
            }
        }

        return $covered;
    }
}
