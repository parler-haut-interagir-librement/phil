<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Privacy;

use DateTimeImmutable;
use Override;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Infrastructure\Doctrine\InvoicingTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\Tax\TaxLine;

/**
 * The invoices' part of an access or erasure request; the data subject is a customer, by their reference.
 *
 * An erasure deletes the drafts and clears the email address of the invoices issued, once they are settled for those
 * still owed; the invoices issued stay, for the accounts. The beneficiary of a line is someone else: the export leaves
 * them out.
 */
final readonly class InvoicingPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'invoicing';

    private const string DAY = 'Y-m-d';

    public function __construct(
        private InvoiceRepository $invoices,
        private InvoiceDesk $desk,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        // A table created without its collation gives the invoices of `Ann` with those of `ann` on MySQL.
        $invoices = array_filter($this->invoices->ofCustomer($subject->value), static fn (Invoice $invoice): bool => $invoice->customer->reference === $subject->value);

        return [] === $invoices ? [] : ['invoices' => array_values(array_map($this->invoice(...), $invoices))];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->desk->forgetCustomer($subject->value);

        return ErasureReport::of(self::MODULE, [InvoicingTables::INVOICES => ErasureEffect::Redacted]);
    }

    /**
     * @return array<string, mixed>
     */
    private function invoice(Invoice $invoice): array
    {
        return [
            'number' => $invoice->number(),
            'status' => $invoice->status()->value,
            'issued_on' => $invoice->issuedOn()?->format(self::DAY),
            'due_on' => $invoice->dueOn()?->format(self::DAY),
            'name' => $invoice->customer->name,
            'email' => $invoice->customer->email,
            'address' => $invoice->customer->address,
            'currency' => $invoice->currency->code,
            'lines' => array_map(static fn (InvoiceLine $line): array => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice->toDecimal(),
                'taxes' => array_map(static fn (TaxLine $tax): array => [
                    'code' => $tax->rate->code,
                    'percent' => $tax->rate->percent(),
                    'amount' => $tax->amount->toDecimal(),
                ], $line->taxes()->lines),
            ], $invoice->lines()),
            'total' => $invoice->total()->toDecimal(),
            'paid' => $invoice->paid()->toDecimal(),
            'discount_taken' => $invoice->discountTaken()?->toDecimal(),
            'balance' => $invoice->balance()->toDecimal(),
            'payments' => array_map(static fn (Payment $payment): array => [
                'received_on' => $payment->receivedOn->format(self::DAY),
                'amount' => $payment->amount->toDecimal(),
                'method' => $payment->method,
                'reference' => $payment->reference,
            ], $invoice->payments()),
            'reminded_on' => array_map(static fn (DateTimeImmutable $day): string => $day->format(self::DAY), $invoice->reminders()),
            'void_reason' => $invoice->voidReason(),
        ];
    }
}
