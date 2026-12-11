<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Application;

use DateTimeImmutable;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;
use Phil\InvoicingBundle\Application\Port\InvoiceSender;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotFound;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotSent;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\ReminderPolicy;
use Phil\Money\Currency;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * What the application does with invoices: drafts them, issues them under the next number, sends them, records their
 * payments, voids them, and reminds customers of those overdue.
 *
 * Each change reads the invoice, changes it and saves it in one transaction of the store.
 */
final readonly class InvoiceDesk
{
    /** The most invoices one reminder run reads. */
    public const int RUN_LIMIT = 500;

    public function __construct(
        private InvoiceRepository $invoices,
        private InvoiceNumbers $numbers,
        private InvoiceTransactions $transactions,
        private ClockInterface $clock,
        private PaymentTerms $terms,
        private ReminderPolicy $reminders,
        private ?InvoiceSender $sender = null,
    ) {
    }

    public function draft(Customer $customer, Currency $currency): Invoice
    {
        $invoice = Invoice::draft(Uuid::v7()->toRfc4122(), $customer, $currency);
        $this->invoices->save($invoice);

        return $invoice;
    }

    public function get(string $id): Invoice
    {
        return $this->invoices->find($id) ?? throw InvoiceNotFound::withId($id);
    }

    public function addLine(string $id, InvoiceLine $line): Invoice
    {
        return $this->change($id, static fn (Invoice $invoice) => $invoice->addLine($line));
    }

    public function removeLine(string $id, int $index): Invoice
    {
        return $this->change($id, static fn (Invoice $invoice) => $invoice->removeLine($index));
    }

    /**
     * Issues the draft today, under the next number and the terms given or the configured ones.
     */
    public function issue(string $id, ?PaymentTerms $terms = null): Invoice
    {
        return $this->change($id, fn (Invoice $invoice) => $invoice->issue($this->numbers->next(), $this->clock->now(), $terms ?? $this->terms));
    }

    /**
     * Sends an issued invoice to its customer; sending it again sends a copy.
     *
     * @throws InvoiceNotSent
     */
    public function send(string $id): Invoice
    {
        $invoice = $this->get($id);

        if (null === $invoice->number()) {
            throw InvoiceNotSent::because('A draft is never sent: it is issued first.');
        }

        ($this->sender ?? throw InvoiceNotSent::noSender())->send($invoice);

        return $invoice;
    }

    /**
     * Records a payment received on a day, today by default.
     */
    public function recordPayment(string $id, string $reference, Money $amount, string $method, ?DateTimeImmutable $receivedOn = null): Invoice
    {
        $payment = Payment::of($reference, $amount, $receivedOn ?? $this->clock->now(), $method);

        return $this->change($id, static fn (Invoice $invoice) => $invoice->recordPayment($payment));
    }

    public function void(string $id, string $reason): Invoice
    {
        return $this->change($id, static fn (Invoice $invoice) => $invoice->void($reason));
    }

    /**
     * Sends each overdue invoice the reminder it is due today, and records it once sent. A reminder that fails is
     * recorded nowhere: the next run tries it again.
     *
     * @param positive-int $limit
     */
    public function remind(int $limit = self::RUN_LIMIT): ReminderRun
    {
        $sender = $this->sender ?? throw InvoiceNotSent::noSender();
        $today = $this->clock->now();
        $reminded = [];
        $failed = [];

        foreach ($this->invoices->overdue($today, min($limit, self::RUN_LIMIT)) as $invoice) {
            $step = $this->reminders->stepDue($invoice, $today);
            $number = $invoice->number() ?? '';

            if (null === $step) {
                continue;
            }

            try {
                $sender->remind($invoice, $step);
            } catch (InvoiceNotSent $exception) {
                $failed[$number] = $exception->getMessage();

                continue;
            }

            $this->change($invoice->id, static fn (Invoice $stored) => $stored->recordReminder($today));
            $reminded[$number] = $step;
        }

        return new ReminderRun($reminded, $failed);
    }

    /**
     * @param callable(Invoice): void $change
     */
    private function change(string $id, callable $change): Invoice
    {
        return $this->transactions->run(function () use ($id, $change): Invoice {
            $invoice = $this->get($id);
            $change($invoice);
            $this->invoices->save($invoice);

            return $invoice;
        });
    }
}
