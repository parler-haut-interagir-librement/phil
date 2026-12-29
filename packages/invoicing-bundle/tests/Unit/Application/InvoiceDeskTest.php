<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use LogicException;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;
use Phil\InvoicingBundle\Application\ReminderRun;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Exception\InvoiceBusy;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotFound;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotSent;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\ReminderPolicy;
use Phil\InvoicingBundle\Infrastructure\Memory\ImmediateTransactions;
use Phil\InvoicingBundle\Infrastructure\Memory\InMemoryInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Memory\SequentialInvoiceNumbers;
use Phil\InvoicingBundle\Tests\Fixture\RecordingSender;
use Phil\InvoicingBundle\Tests\Fixture\RecordingTransactions;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Uuid;

#[CoversClass(InvoiceDesk::class)]
#[CoversClass(ReminderRun::class)]
final class InvoiceDeskTest extends TestCase
{
    private InMemoryInvoiceRepository $invoices;

    private MockClock $clock;

    private RecordingSender $sender;

    protected function setUp(): void
    {
        $this->invoices = new InMemoryInvoiceRepository();
        $this->clock = new MockClock('2026-12-01 10:00:00 UTC');
        $this->sender = new RecordingSender(['INV-00000002']);
    }

    public function testFromTheDraftToTheLastPayment(): void
    {
        $desk = $this->desk();
        $draft = $desk->draft(Customer::of('C-1', 'Ann', 'ann@example.org'), Currency::of('CAD'));

        self::assertTrue(Uuid::isValid($draft->id));
        self::assertSame('7', $draft->id[14], 'A UUID v7, which sorts as it was drafted.');
        self::assertSame(InvoiceStatus::Draft, $this->invoices->find($draft->id)?->status(), 'The draft is saved.');

        $desk->addLine($draft->id, $this->line('Consulting', 10_000));
        $desk->addLine($draft->id, $this->line('Typo', 1));
        self::assertCount(1, $desk->removeLine($draft->id, 1)->lines());

        $issued = $desk->issue($draft->id);
        self::assertSame('INV-00000001', $issued->number());
        self::assertSame('2026-12-01', $issued->issuedOn()?->format('Y-m-d'));
        self::assertSame('2026-12-31', $issued->dueOn()?->format('Y-m-d'), 'The configured terms.');
        self::assertSame('INV-00000001', $desk->get($draft->id)->number(), 'Saved once issued.');

        $desk->send($draft->id);
        self::assertSame(['INV-00000001'], $this->sender->sent);

        $partial = $desk->recordPayment($draft->id, 'ch_1', Money::of(4_000, Currency::of('CAD')), 'card');
        self::assertSame('2026-12-01', $partial->payments()[0]->receivedOn->format('Y-m-d'), 'Received today by default.');

        $paid = $desk->recordPayment($draft->id, 'ch_2', Money::of(6_000, Currency::of('CAD')), 'transfer', new DateTimeImmutable('2026-12-20'));
        self::assertSame(InvoiceStatus::Paid, $paid->status());
        self::assertSame(InvoiceStatus::Paid, $desk->get($draft->id)->status());
        self::assertSame('2026-12-20', $paid->payments()[1]->receivedOn->format('Y-m-d'));
    }

    public function testTermsOfItsOwn(): void
    {
        $desk = $this->desk();
        $id = $this->draftWithALine($desk);

        self::assertSame('2026-12-16', $desk->issue($id, PaymentTerms::net(15))->dueOn()?->format('Y-m-d'));
    }

    public function testVoiding(): void
    {
        $desk = $this->desk();
        $id = $this->draftWithALine($desk);

        self::assertSame(InvoiceStatus::Void, $desk->void($id, 'Typed twice')->status());
        self::assertSame('Typed twice', $desk->get($id)->voidReason());
    }

    public function testAnUnknownInvoice(): void
    {
        $this->expectException(InvoiceNotFound::class);
        $this->expectExceptionMessageIs('No invoice has the identifier "nope".');

        $this->desk()->addLine('nope', $this->line('Thing', 1));
    }

    public function testAnUnknownInvoiceIsNotRead(): void
    {
        $this->expectException(InvoiceNotFound::class);
        $this->expectExceptionMessageIs('No invoice has the identifier "nope".');

        $this->desk()->get('nope');
    }

    public function testARefusedChangeIsNotSaved(): void
    {
        $desk = $this->desk();
        $id = $this->draftWithALine($desk);
        $desk->issue($id);

        try {
            $desk->recordPayment($id, 'ch_1', Money::of(999_999, Currency::of('CAD')), 'card');
            self::fail('A payment above the balance was taken.');
        } catch (InvalidInvoice) {
        }

        self::assertSame([], $desk->get($id)->payments());
    }

    public function testTheChangeRunsInsideTheTransaction(): void
    {
        $transactions = new RecordingTransactions();
        $numbers = new readonly class($transactions) implements InvoiceNumbers {
            public function __construct(private RecordingTransactions $transactions)
            {
            }

            public function next(): string
            {
                if (!$this->transactions->open) {
                    throw new LogicException('A number is taken inside a transaction.');
                }

                return 'INV-1';
            }
        };
        $desk = new InvoiceDesk($this->invoices, $numbers, $transactions, $this->clock, PaymentTerms::net(30), ReminderPolicy::of());
        $id = $desk->draft(Customer::of('C-1', 'Ann'), Currency::of('CAD'))->id;
        $desk->addLine($id, $this->line('Thing', 100));

        self::assertSame('INV-1', $desk->issue($id)->number());
        self::assertSame(2, $transactions->runs);
    }

    public function testADraftIsNeverSent(): void
    {
        $desk = $this->desk();
        $id = $this->draftWithALine($desk);

        $this->expectException(InvoiceNotSent::class);
        $this->expectExceptionMessageIs('A draft is never sent: it is issued first.');

        $desk->send($id);
    }

    public function testNothingIsSentWithoutASender(): void
    {
        $desk = $this->desk(false);
        $id = $this->draftWithALine($desk);
        $desk->issue($id);

        try {
            $desk->send($id);
            self::fail('An invoice was sent without a sender.');
        } catch (InvoiceNotSent $invoiceNotSent) {
            self::assertSame(InvoiceNotSent::noSender()->getMessage(), $invoiceNotSent->getMessage());
        }

        $this->expectException(InvoiceNotSent::class);
        $desk->remind();
    }

    public function testRemindingTheOverdue(): void
    {
        $desk = $this->desk();
        $first = $this->issuedOn($desk, '2026-11-01');
        $failing = $this->issuedOn($desk, '2026-11-01');
        $notYet = $this->issuedOn($desk, '2026-12-05');
        $paid = $this->issuedOn($desk, '2026-10-01');
        $desk->recordPayment($paid, 'ch_1', Money::of(100, Currency::of('CAD')), 'card');

        $this->clock->modify('2027-01-01 08:00');
        $run = $desk->remind();

        self::assertSame(['INV-00000001' => 1], $run->reminded);
        self::assertSame(['INV-00000002' => 'The mail server is down.'], $run->failed);
        self::assertSame(['INV-00000001 #1'], $this->sender->reminded);
        self::assertSame(['2027-01-01'], array_map(static fn (DateTimeImmutable $day): string => $day->format('Y-m-d'), $desk->get($first)->reminders()));
        self::assertSame([], $desk->get($failing)->reminders(), 'A failed reminder is tried again on the next run.');
        self::assertSame([], $desk->get($notYet)->reminders());

        self::assertSame([], $desk->remind()->reminded, 'Never twice a day.');

        $this->clock->modify('2027-01-07');
        self::assertSame(['INV-00000001' => 2, 'INV-00000003' => 1], $desk->remind()->reminded);
    }

    public function testTheLimitCountsTheRemindersTried(): void
    {
        $this->sender = new RecordingSender(['INV-00000001']);
        $desk = $this->desk();
        $this->issuedOn($desk, '2026-11-01');
        $this->issuedOn($desk, '2026-11-02');
        $this->issuedOn($desk, '2026-11-03');
        $this->clock->modify('2027-01-01');

        self::assertEquals(new ReminderRun(['INV-00000002' => 1], ['INV-00000001' => 'The mail server is down.']), $desk->remind(2));
        self::assertSame(['INV-00000002 #1'], $this->sender->reminded, 'A failure is a try.');
    }

    public function testAnInvoiceWithAllItsRemindersKeepsNoOtherFromTheirs(): void
    {
        $this->sender = new RecordingSender();
        $desk = $this->desk();
        $this->issuedOn($desk, '2026-01-01');
        $this->clock->modify('2026-06-01');

        for ($reminder = 0; $reminder < 3; ++$reminder) {
            $desk->remind();
            $this->clock->modify('+1 day');
        }

        $this->issuedOn($desk, '2026-11-01');
        $this->clock->modify('2026-12-02');

        self::assertSame(['INV-00000002' => 1], $desk->remind(1)->reminded);
    }

    public function testARunReadsEveryPageOfTheOverdue(): void
    {
        $this->sender = new RecordingSender();
        $desk = $this->desk();

        for ($invoice = 0; $invoice < InvoiceDesk::PAGE; ++$invoice) {
            $id = $this->issuedOn($desk, '2026-01-01');
            $exhausted = $desk->get($id);
            array_map($exhausted->recordReminder(...), [new DateTimeImmutable('2026-02-01'), new DateTimeImmutable('2026-02-07'), new DateTimeImmutable('2026-03-02')]);
            $this->invoices->save($exhausted);
        }

        $this->issuedOn($desk, '2026-11-01');
        $this->clock->modify('2026-12-02');

        self::assertSame(['INV-00000101' => 1], $desk->remind()->reminded);
    }

    public function testARunTriesNoMoreThanItsCeiling(): void
    {
        $overdue = [];

        for ($number = 1; $number <= InvoiceDesk::RUN_LIMIT + 1; ++$number) {
            $overdue['I-'.$number] = Invoice::draft('I-'.$number, Customer::of('C-1', 'Ann'), Currency::of('CAD'));
            $overdue['I-'.$number]->addLine($this->line('Thing', 100));
            $overdue['I-'.$number]->issue('INV-'.$number, new DateTimeImmutable('2026-10-01'), PaymentTerms::net(30));
        }

        $invoices = self::createStub(InvoiceRepository::class);
        $invoices->method('overdue')->willReturnOnConsecutiveCalls(...array_chunk($overdue, InvoiceDesk::PAGE));
        $invoices->method('find')->willReturnCallback(static fn (string $id): Invoice => $overdue[$id]);
        $invoices->method('findForChange')->willReturnCallback(static fn (string $id): Invoice => $overdue[$id]);
        $sender = new RecordingSender();

        $run = new InvoiceDesk($invoices, new SequentialInvoiceNumbers(), new ImmediateTransactions(), $this->clock, PaymentTerms::net(30), ReminderPolicy::of(), $sender)->remind(10_000);

        self::assertCount(500, $run->reminded);
    }

    public function testAnInvoicePaidDuringTheRunIsNotRemindedOfAndTheNextIs(): void
    {
        $desk = $this->twoOverdue();
        $this->issuedOn($desk, '2026-11-03');
        $this->clock->modify('2027-01-01');
        $this->sender->onRemind = fn (Invoice $invoice) => 'INV-00000001' === $invoice->number() ? $this->pay('INV-00000002') : null;

        self::assertEquals(new ReminderRun(['INV-00000001' => 1, 'INV-00000003' => 1]), $desk->remind());
        self::assertSame(['INV-00000001 #1', 'INV-00000003 #1'], $this->sender->reminded);
    }

    public function testAnInvoicePaidWhileItsReminderIsSentDoesNotStopTheRun(): void
    {
        $desk = $this->twoOverdue();
        $this->sender->onRemind = fn (Invoice $invoice) => 'INV-00000001' === $invoice->number() ? $this->pay('INV-00000001') : null;

        self::assertEquals(new ReminderRun(['INV-00000001' => 1, 'INV-00000002' => 1]), $desk->remind());
        self::assertSame(InvoiceStatus::Paid, $this->invoices->findByNumber('INV-00000001')?->status());
    }

    public function testAReminderCarriesTheBalanceOfItsMoment(): void
    {
        $desk = $this->twoOverdue();
        $this->sender->onRemind = fn (Invoice $invoice) => 'INV-00000001' === $invoice->number() ? $this->pay('INV-00000002', 30) : null;
        $desk->remind();

        self::assertSame(70, $this->sender->invoices[1]->balance()->minorUnits);
    }

    public function testAReminderSentButNotRecordedIsAFailureAndTheRunGoesOn(): void
    {
        $this->twoOverdue();
        $busy = new class implements InvoiceTransactions {
            private int $runs = 0;

            public function run(Closure $change): mixed
            {
                return 1 === ++$this->runs ? throw InvoiceBusy::after(5, new LogicException()) : $change();
            }
        };
        $desk = new InvoiceDesk($this->invoices, new SequentialInvoiceNumbers(), $busy, $this->clock, PaymentTerms::net(30), ReminderPolicy::of(), $this->sender);

        self::assertEquals(new ReminderRun(['INV-00000002' => 1], ['INV-00000001' => 'Sent, but not recorded: the next run sends it again.']), $desk->remind());
    }

    public function testAnInvoiceRemovedDuringTheRunIsPassedOver(): void
    {
        $desk = $this->twoOverdue();
        $this->sender->onRemind = function (): void {
            foreach ($this->invoices->ofCustomer('C-1') as $invoice) {
                $this->invoices->remove($invoice->id);
            }
        };

        self::assertEquals(new ReminderRun(['INV-00000001' => 1]), $desk->remind());
    }

    /**
     * The page read says that no reminder is due: the invoice is not read a second time.
     */
    public function testAnInvoiceDueNoReminderIsReadOnce(): void
    {
        $desk = $this->twoOverdue();
        $desk->remind();

        $invoices = $this->createMock(InvoiceRepository::class);
        $invoices->method('overdue')->willReturnOnConsecutiveCalls($this->invoices->overdue($this->clock->now(), 2), []);
        $invoices->expects(self::never())->method('find');

        self::assertEquals(new ReminderRun(), new InvoiceDesk($invoices, new SequentialInvoiceNumbers(), new ImmediateTransactions(), $this->clock, PaymentTerms::net(30), ReminderPolicy::of(), $this->sender)->remind());
    }

    public function testAChangeStartsFromTheInvoiceLockedInItsTransaction(): void
    {
        $id = $this->draftWithALine($this->desk());
        $transactions = new RecordingTransactions();
        $invoices = $this->createMock(InvoiceRepository::class);
        $invoices->expects(self::once())->method('findForChange')->with($id)->willReturnCallback(function (string $id) use ($transactions): ?Invoice {
            self::assertTrue($transactions->open);

            return $this->invoices->find($id);
        });
        $invoices->expects(self::never())->method('find');
        $invoices->expects(self::once())->method('save');

        new InvoiceDesk($invoices, new SequentialInvoiceNumbers(), $transactions, $this->clock, PaymentTerms::net(30), ReminderPolicy::of())->void($id, 'Typed twice');
    }

    public function testForgettingACustomer(): void
    {
        $desk = $this->desk();
        $customer = Customer::of('ann', 'Ann', 'ann@example.org');
        $issued = function (Customer $customer) use ($desk): string {
            $id = $desk->draft($customer, Currency::of('CAD'))->id;
            $desk->addLine($id, $this->line('Thing', 100));
            $desk->issue($id);

            return $id;
        };
        $draft = $desk->draft($customer, Currency::of('CAD'))->id;
        $voidedDraft = $desk->draft($customer, Currency::of('CAD'))->id;
        $desk->void($voidedDraft, 'Typed twice');
        $paid = $issued($customer);
        $desk->recordPayment($paid, 'p1', Money::of(100, Currency::of('CAD')), 'card');
        $owed = $issued($customer);
        $others = $issued(Customer::of('bob', 'Bob', 'bob@example.org'));

        $desk->forgetCustomer('ann');
        $desk->forgetCustomer('ann');

        self::assertNull($this->invoices->find($draft));
        self::assertNull($this->invoices->find($voidedDraft));
        self::assertNull($desk->get($paid)->customer->email);
        self::assertSame('INV-00000001', $desk->get($paid)->number());
        self::assertSame('ann@example.org', $desk->get($owed)->customer->email, 'Owed: its reminders still go out.');
        self::assertSame('bob@example.org', $desk->get($others)->customer->email);

        $desk->recordPayment($owed, 'p2', Money::of(100, Currency::of('CAD')), 'card');
        self::assertNull($desk->get($owed)->customer->email);
    }

    /**
     * A table created without its collation gives the invoices of `Ann` with those of `ann` on MySQL; and an invoice may
     * be gone since they were read.
     */
    public function testForgettingACustomerTouchesNoOneElse(): void
    {
        $desk = $this->desk();
        $other = $desk->draft(Customer::of('Ann', 'Ann'), Currency::of('CAD'));
        $gone = $desk->draft(Customer::of('ann', 'Ann'), Currency::of('CAD'));
        $invoices = $this->createMock(InvoiceRepository::class);
        $invoices->method('ofCustomer')->willReturn([$other, $gone]);
        $invoices->expects(self::once())->method('findForChange')->with($gone->id)->willReturn(null);
        $invoices->expects(self::never())->method('remove');
        $invoices->expects(self::never())->method('save');
        $transactions = new RecordingTransactions();

        new InvoiceDesk($invoices, new SequentialInvoiceNumbers(), $transactions, $this->clock, PaymentTerms::net(30), ReminderPolicy::of())->forgetCustomer('ann');

        self::assertSame(1, $transactions->runs);
    }

    private function desk(bool $sender = true): InvoiceDesk
    {
        return new InvoiceDesk($this->invoices, new SequentialInvoiceNumbers(), new ImmediateTransactions(), $this->clock, PaymentTerms::net(30), ReminderPolicy::of(), $sender ? $this->sender : null);
    }

    private function draftWithALine(InvoiceDesk $desk): string
    {
        $id = $desk->draft(Customer::of('C-1', 'Ann'), Currency::of('CAD'))->id;
        $desk->addLine($id, $this->line('Thing', 100));

        return $id;
    }

    private function issuedOn(InvoiceDesk $desk, string $day): string
    {
        $this->clock->modify($day);
        $id = $this->draftWithALine($desk);
        $desk->issue($id);

        return $id;
    }

    private function twoOverdue(): InvoiceDesk
    {
        $this->sender = new RecordingSender();
        $desk = $this->desk();
        $this->issuedOn($desk, '2026-11-01');
        $this->issuedOn($desk, '2026-11-02');
        $this->clock->modify('2027-01-01');

        return $desk;
    }

    private function pay(string $number, int $cents = 100): void
    {
        $id = $this->invoices->findByNumber($number)->id ?? throw new LogicException('No such invoice.');
        $this->desk()->recordPayment($id, 'ch_'.$number, Money::of($cents, Currency::of('CAD')), 'card');
    }

    private function line(string $description, int $cents): InvoiceLine
    {
        return InvoiceLine::of($description, 1, Money::of($cents, Currency::of('CAD')));
    }
}
