<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\Model;

use DateTimeImmutable;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\Day;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\Text;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * An invoice, from its draft to its last payment.
 *
 * **A draft changes; an issued invoice does not.** Lines are added and removed while it is a draft; issuing gives it its
 * number, its date, its terms and its due date, and from then on only payments and reminders are added to it. A
 * mistake on an issued invoice is voided, never edited, as long as nothing was paid on it.
 *
 * **The balance is what is still owed.** Each payment lowers it and is refused above it; the payment that brings it to
 * zero settles the invoice. Within the period of an early payment discount, a payment of the balance less the discount
 * settles it too, and the discount is recorded as taken.
 *
 * **The email address is the only part of an issued invoice an erasure clears**: it serves to send and to remind, and the
 * accounts do without it.
 */
final class Invoice
{
    public const int MAX_LINES = 500;

    public const int MAX_PAYMENTS = 500;

    /** @var list<InvoiceLine> */
    private array $lines = [];

    private InvoiceStatus $status = InvoiceStatus::Draft;

    private ?string $number = null;

    private ?DateTimeImmutable $issuedOn = null;

    private ?PaymentTerms $terms = null;

    /** @var list<Payment> */
    private array $payments = [];

    private ?Money $discountTaken = null;

    /** @var list<DateTimeImmutable> */
    private array $reminders = [];

    private ?string $voidReason = null;

    private bool $forgetsEmailOnceSettled = false;

    private function __construct(
        public readonly string $id,
        public private(set) Customer $customer,
        public readonly Currency $currency,
    ) {
    }

    public static function draft(string $id, Customer $customer, Currency $currency): self
    {
        return new self(Text::reference($id, 'An invoice identifier'), $customer, $currency);
    }

    /**
     * An invoice as it was stored, checked again as it is read back.
     *
     * @param list<InvoiceLine>       $lines
     * @param list<Payment>           $payments
     * @param list<DateTimeImmutable> $reminders
     */
    public static function restore(
        string $id,
        Customer $customer,
        Currency $currency,
        InvoiceStatus $status,
        array $lines,
        ?string $number = null,
        ?DateTimeImmutable $issuedOn = null,
        ?PaymentTerms $terms = null,
        array $payments = [],
        ?Money $discountTaken = null,
        array $reminders = [],
        ?string $voidReason = null,
        bool $forgetsEmailOnceSettled = false,
    ): self {
        $invoice = self::draft($id, $customer, $currency);

        foreach ($lines as $line) {
            $invoice->addLine($line);
        }

        if (null !== $number || $issuedOn instanceof DateTimeImmutable || $terms instanceof PaymentTerms) {
            $invoice->issue($number ?? '', $issuedOn ?? throw InvalidInvoice::because('An issued invoice has its date.'), $terms ?? throw InvalidInvoice::because('An issued invoice has its terms.'));
        }

        // The reminders were sent while the invoice was owed, before the payment that settled it.
        foreach ($reminders as $reminder) {
            $invoice->recordReminder($reminder);
        }

        foreach ($payments as $payment) {
            $invoice->pay($payment, $discountTaken);
        }

        if ($discountTaken instanceof Money && !$discountTaken->equals($invoice->discountTaken ?? Money::zero($currency))) {
            throw InvalidInvoice::because('A discount is taken by the payment that settles the invoice within its period.');
        }

        if (null !== $voidReason) {
            $invoice->void($voidReason);
        }

        if ($invoice->status !== $status) {
            throw InvalidInvoice::because(\sprintf('An invoice stored as %s reads back as %s.', $status->value, $invoice->status->value));
        }

        if ($forgetsEmailOnceSettled) {
            $invoice->forgetEmail();
        }

        return $invoice;
    }

    public function addLine(InvoiceLine $line): void
    {
        $this->mustBe(InvoiceStatus::Draft, 'Lines are added to a draft only.');

        if (!$line->unitPrice->currency->equals($this->currency)) {
            throw InvalidInvoice::because(\sprintf('The invoice is in %s: a line in %s does not go on it.', $this->currency, $line->unitPrice->currency));
        }

        if (\count($this->lines) >= self::MAX_LINES) {
            throw InvalidInvoice::because(\sprintf('An invoice holds up to %d lines.', self::MAX_LINES));
        }

        $this->lines[] = $line;
    }

    public function removeLine(int $index): void
    {
        $this->mustBe(InvoiceStatus::Draft, 'Lines are removed from a draft only.');

        if (!isset($this->lines[$index])) {
            throw InvalidInvoice::because(\sprintf('The invoice has no line %d.', $index));
        }

        array_splice($this->lines, $index, 1);
    }

    /**
     * Numbers and dates the draft: it is owed from then on.
     */
    public function issue(string $number, DateTimeImmutable $on, PaymentTerms $terms): void
    {
        $this->mustBe(InvoiceStatus::Draft, 'Only a draft is issued.');

        if (1 !== preg_match('/^[\x21-\x7E]{1,32}$/D', $number)) {
            throw InvalidInvoice::because('An invoice number is 1 to 32 visible ASCII characters.');
        }

        if ([] === $this->lines) {
            throw InvalidInvoice::because('An invoice is issued with one line or more.');
        }

        if (!$this->total()->isPositive()) {
            throw InvalidInvoice::because('An invoice is issued for an amount above zero.');
        }

        $this->number = $number;
        $this->issuedOn = Day::of($on);
        $this->terms = $terms;
        $this->status = InvoiceStatus::Open;
    }

    public function recordPayment(Payment $payment): void
    {
        $this->pay($payment);
    }

    /**
     * Voids a draft, or an issued invoice nothing was paid on: its number stays used, and the invoice stays readable.
     */
    public function void(string $reason): void
    {
        if (InvoiceStatus::Draft !== $this->status && InvoiceStatus::Open !== $this->status) {
            throw InvalidInvoice::because('A paid or void invoice is never voided.');
        }

        if ([] !== $this->payments) {
            throw InvalidInvoice::because('An invoice something was paid on is never voided: its payments are refunded first.');
        }

        $this->voidReason = Text::printable($reason, 500, 'The reason of a void');
        $this->status = InvoiceStatus::Void;
        $this->forgetEmailIfAsked();
    }

    /**
     * Clears the customer's email address, for an erasure request: now, or, while the invoice is owed and its reminders
     * need it, once it is paid or voided.
     */
    public function forgetEmail(): void
    {
        $this->forgetsEmailOnceSettled = InvoiceStatus::Open === $this->status && null !== $this->customer->email;

        if (!$this->forgetsEmailOnceSettled) {
            $this->customer = $this->customer->withoutEmail();
        }
    }

    /**
     * Whether the email address is kept only until the invoice is paid or voided.
     */
    public function forgetsEmailOnceSettled(): bool
    {
        return $this->forgetsEmailOnceSettled;
    }

    public function recordReminder(DateTimeImmutable $on): void
    {
        $this->mustBe(InvoiceStatus::Open, 'Only an open invoice is reminded of.');
        $this->reminders[] = Day::of($on);
    }

    public function status(): InvoiceStatus
    {
        return $this->status;
    }

    public function number(): ?string
    {
        return $this->number;
    }

    public function issuedOn(): ?DateTimeImmutable
    {
        return $this->issuedOn;
    }

    public function terms(): ?PaymentTerms
    {
        return $this->terms;
    }

    public function dueOn(): ?DateTimeImmutable
    {
        return $this->issuedOn instanceof DateTimeImmutable ? $this->terms?->dueOn($this->issuedOn) : null;
    }

    /**
     * The last day the early payment discount is earned, or `null` when the invoice is a draft or its terms have none.
     */
    public function discountUntil(): ?DateTimeImmutable
    {
        return $this->issuedOn instanceof DateTimeImmutable ? $this->terms?->discountUntil($this->issuedOn) : null;
    }

    /**
     * @return list<InvoiceLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    /**
     * @return list<Payment>
     */
    public function payments(): array
    {
        return $this->payments;
    }

    /**
     * @return list<DateTimeImmutable> the days a reminder was sent, oldest first
     */
    public function reminders(): array
    {
        return $this->reminders;
    }

    public function voidReason(): ?string
    {
        return $this->voidReason;
    }

    public function discountTaken(): ?Money
    {
        return $this->discountTaken;
    }

    public function subtotal(): Money
    {
        $subtotal = Money::zero($this->currency);

        foreach ($this->lines as $line) {
            $subtotal = $subtotal->add($line->subtotal());
        }

        return $subtotal;
    }

    /**
     * Each tax summed over the lines by its code, each line rounded on its own.
     *
     * @return array<string, Money> rate code → amount, in the order the codes first appear
     */
    public function taxes(): array
    {
        $taxes = [];

        foreach ($this->lines as $line) {
            foreach ($line->taxes()->lines as $tax) {
                $taxes[$tax->rate->code] = ($taxes[$tax->rate->code] ?? Money::zero($this->currency))->add($tax->amount);
            }
        }

        return $taxes;
    }

    public function total(): Money
    {
        return Money::sum($this->subtotal(), ...$this->taxes());
    }

    public function paid(): Money
    {
        return Money::sum(Money::zero($this->currency), ...array_map(static fn (Payment $payment): Money => $payment->amount, $this->payments));
    }

    /**
     * What is still owed: the total less the payments and the discount taken.
     */
    public function balance(): Money
    {
        return $this->total()->subtract($this->paid())->subtract($this->discountTaken ?? Money::zero($this->currency));
    }

    /**
     * What settles the invoice on a day: the balance, less the discount within its period.
     */
    public function amountToSettleOn(DateTimeImmutable $on): Money
    {
        return $this->balance()->subtract($this->discountOn($on));
    }

    /**
     * The days an open invoice is past its due date on a day; zero when it is not.
     */
    public function daysOverdue(DateTimeImmutable $on): int
    {
        $dueOn = $this->dueOn();

        if (InvoiceStatus::Open !== $this->status || !$dueOn instanceof DateTimeImmutable) {
            return 0;
        }

        return max(0, Day::between($dueOn, $on));
    }

    private function pay(Payment $payment, ?Money $storedDiscount = null): void
    {
        $this->mustBe(InvoiceStatus::Open, 'Payments are recorded on an open invoice only.');

        if (!$payment->amount->currency->equals($this->currency)) {
            throw InvalidInvoice::because(\sprintf('The invoice is in %s: a payment in %s does not settle it.', $this->currency, $payment->amount->currency));
        }

        foreach ($this->payments as $recorded) {
            if ($recorded->reference === $payment->reference) {
                throw InvalidInvoice::because(\sprintf('The payment "%s" is already recorded on the invoice.', $payment->reference));
            }
        }

        if (\count($this->payments) >= self::MAX_PAYMENTS) {
            throw InvalidInvoice::because(\sprintf('An invoice takes up to %d payments.', self::MAX_PAYMENTS));
        }

        $balance = $this->balance();
        // Read back from storage, the discount is the one recorded when it was taken, the day of the payment aside.
        $discount = $storedDiscount ?? $this->discountOn($payment->receivedOn);

        if ($payment->amount->isGreaterThan($balance)) {
            throw InvalidInvoice::because(\sprintf('The payment of %s is above the balance of %s.', $payment->amount->toDecimal(), $balance->toDecimal()));
        }

        $this->payments[] = $payment;

        if ($payment->amount->equals($balance)) {
            $this->status = InvoiceStatus::Paid;
        } elseif ($discount->isPositive() && $payment->amount->equals($balance->subtract($discount))) {
            $this->discountTaken = $discount;
            $this->status = InvoiceStatus::Paid;
        }

        if (InvoiceStatus::Paid === $this->status) {
            $this->forgetEmailIfAsked();
        }
    }

    private function forgetEmailIfAsked(): void
    {
        if ($this->forgetsEmailOnceSettled) {
            $this->forgetEmail();
        }
    }

    private function discountOn(DateTimeImmutable $on): Money
    {
        $until = $this->discountUntil();

        if (!$until instanceof DateTimeImmutable || !$this->terms instanceof PaymentTerms || Day::between(Day::of($on), $until) < 0) {
            return Money::zero($this->currency);
        }

        return $this->terms->discountOn($this->total());
    }

    private function mustBe(InvoiceStatus $status, string $otherwise): void
    {
        if ($status !== $this->status) {
            throw InvalidInvoice::because($otherwise);
        }
    }
}
