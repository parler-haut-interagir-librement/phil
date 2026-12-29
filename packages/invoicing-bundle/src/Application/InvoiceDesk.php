<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Application;

use DateTimeImmutable;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;
use Phil\InvoicingBundle\Application\Port\InvoiceSender;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Exception\InvoiceBusy;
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
 * Each change locks the invoice, reads it, changes it and saves it in one transaction of the store.
 */
final readonly class InvoiceDesk
{
    /** The most reminders one run tries. */
    public const int RUN_LIMIT = 500;

    /** The overdue invoices a run reads at once. */
    public const int PAGE = 100;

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
     * Every overdue invoice is read, a page after the other: the limit counts the reminders tried, sent or failed. Each
     * invoice is read again just before its reminder, for the payments received since the page was read.
     *
     * @param positive-int $limit
     */
    public function remind(int $limit = self::RUN_LIMIT): ReminderRun
    {
        $sender = $this->sender ?? throw InvoiceNotSent::noSender();
        $today = $this->clock->now();
        $limit = min($limit, self::RUN_LIMIT);
        $reminded = [];
        $failed = [];
        $last = null;

        while ([] !== $page = $this->invoices->overdue($today, self::PAGE, $last)) {
            foreach ($page as $overdue) {
                if (null === $this->reminders->stepDue($overdue, $today)) {
                    continue;
                }

                $invoice = $this->invoices->find($overdue->id);
                $step = $invoice instanceof Invoice ? $this->reminders->stepDue($invoice, $today) : null;

                if (!$invoice instanceof Invoice || null === $step) {
                    continue;
                }

                $number = $invoice->number() ?? '';

                try {
                    $sender->remind($invoice, $step);
                    $this->recordReminder($invoice->id, $today);
                    $reminded[$number] = $step;
                } catch (InvoiceNotSent $exception) {
                    $failed[$number] = $exception->getMessage();
                } catch (InvoiceBusy) {
                    $failed[$number] = 'Sent, but not recorded: the next run sends it again.';
                }

                if (\count($reminded) + \count($failed) >= $limit) {
                    return new ReminderRun($reminded, $failed);
                }
            }

            $last = array_last($page);
        }

        return new ReminderRun($reminded, $failed);
    }

    /**
     * Forgets a customer, for an erasure request: their drafts are deleted, and the email address of their invoices
     * issued is cleared, at once when paid or void, once settled otherwise. The rest of an invoice issued stays, for the
     * accounts.
     */
    public function forgetCustomer(string $reference): void
    {
        foreach ($this->invoices->ofCustomer($reference) as $invoice) {
            // A table created without its collation gives the invoices of `Ann` with those of `ann` on MySQL.
            if ($invoice->customer->reference === $reference) {
                $this->transactions->run(fn () => $this->forgetCustomerOf($invoice->id));
            }
        }
    }

    private function forgetCustomerOf(string $id): void
    {
        $invoice = $this->invoices->findForChange($id);

        if (!$invoice instanceof Invoice) {
            return;
        }

        if (null === $invoice->number()) {
            $this->invoices->remove($id);

            return;
        }

        $invoice->forgetEmail();
        $this->invoices->save($invoice);
    }

    private function recordReminder(string $id, DateTimeImmutable $today): void
    {
        try {
            $this->change($id, static fn (Invoice $stored) => $stored->recordReminder($today));
        } catch (InvalidInvoice|InvoiceNotFound) {
            // Paid, voided or removed while its reminder was being sent: nothing is left to record.
        }
    }

    /**
     * @param callable(Invoice): void $change
     */
    private function change(string $id, callable $change): Invoice
    {
        return $this->transactions->run(function () use ($id, $change): Invoice {
            $invoice = $this->invoices->findForChange($id) ?? throw InvoiceNotFound::withId($id);
            $change($invoice);
            $this->invoices->save($invoice);

            return $invoice;
        });
    }
}
