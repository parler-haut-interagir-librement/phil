<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Application;

use DateTimeImmutable;
use LogicException;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;
use Phil\InvoicingBundle\Application\ReminderRun;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotFound;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotSent;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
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

    public function testARunReadsUpToItsLimit(): void
    {
        $this->sender = new RecordingSender();
        $desk = $this->desk();
        $this->issuedOn($desk, '2026-11-01');
        $this->issuedOn($desk, '2026-11-02');
        $this->clock->modify('2027-01-01');

        self::assertSame(['INV-00000001' => 1], $desk->remind(1)->reminded);
        self::assertSame(['INV-00000002' => 1], $desk->remind(InvoiceDesk::RUN_LIMIT + 1)->reminded);
    }

    public function testARunReadsNoMoreThanItsCeiling(): void
    {
        $invoices = $this->createMock(InvoiceRepository::class);
        $invoices->expects(self::once())->method('overdue')->with(self::anything(), 500)->willReturn([]);
        $desk = new InvoiceDesk($invoices, new SequentialInvoiceNumbers(), new ImmediateTransactions(), $this->clock, PaymentTerms::net(30), ReminderPolicy::of(), $this->sender);

        self::assertEquals(new ReminderRun(), $desk->remind(10_000));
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

    private function line(string $description, int $cents): InvoiceLine
    {
        return InvoiceLine::of($description, 1, Money::of($cents, Currency::of('CAD')));
    }
}
