<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Storage;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\ValueObject\Beneficiary;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;
use Phil\Tax\Exception\TaxException;
use Phil\Tax\TaxRate;

/**
 * An invoice as one JSON document, the way the stores keep it: amounts in minor units, days as `Y-m-d`, rates in parts
 * per million, never a float. A line sold for no one else has no `beneficiary` key, as in the documents written before
 * lines had one, and `forgets_email_once_settled` is there only while an erasure waits for the invoice to be settled.
 *
 * A document is read strictly: a key missing, a value of the wrong type or an invoice its own rules refuse throws
 * InvalidInvoice, and nothing else.
 */
final class InvoiceDocument
{
    private const string DAY = 'Y-m-d';

    private function __construct()
    {
    }

    public static function encode(Invoice $invoice): string
    {
        $terms = $invoice->terms();

        return json_encode([
            'customer' => [
                'reference' => $invoice->customer->reference,
                'name' => $invoice->customer->name,
                'email' => $invoice->customer->email,
                'address' => $invoice->customer->address,
            ],
            'currency' => $invoice->currency->code,
            'status' => $invoice->status()->value,
            'lines' => array_map(static fn (InvoiceLine $line): array => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice->minorUnits,
                'taxes' => array_map(static fn (TaxRate $rate): array => ['code' => $rate->code, 'ppm' => $rate->partsPerMillion], $line->taxRates),
            ] + ($line->beneficiary instanceof Beneficiary ? ['beneficiary' => ['payee' => $line->beneficiary->payee, 'rule' => $line->beneficiary->rule]] : []), $invoice->lines()),
            'number' => $invoice->number(),
            'issued_on' => $invoice->issuedOn()?->format(self::DAY),
            'terms' => $terms instanceof PaymentTerms ? ['net_days' => $terms->netDays, 'discount_ppm' => $terms->discountPartsPerMillion, 'discount_days' => $terms->discountDays] : null,
            'payments' => array_map(static fn (Payment $payment): array => [
                'reference' => $payment->reference,
                'amount' => $payment->amount->minorUnits,
                'received_on' => $payment->receivedOn->format(self::DAY),
                'method' => $payment->method,
            ], $invoice->payments()),
            'discount_taken' => $invoice->discountTaken()?->minorUnits,
            'reminders' => array_map(static fn (DateTimeImmutable $day): string => $day->format(self::DAY), $invoice->reminders()),
            'void_reason' => $invoice->voidReason(),
        ] + ($invoice->forgetsEmailOnceSettled() ? ['forgets_email_once_settled' => true] : []), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    public static function decode(string $id, string $document): Invoice
    {
        try {
            $data = json_decode($document, true, 8, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidInvoice::because('A stored invoice is not JSON: '.$jsonException->getMessage());
        }

        try {
            return self::invoice($id, new Fields($data, 'invoice'));
        } catch (MoneyException|TaxException $exception) {
            throw InvalidInvoice::because($exception->getMessage());
        }
    }

    private static function invoice(string $id, Fields $data): Invoice
    {
        $currency = Currency::of($data->string('currency'));
        $customer = $data->fields('customer');
        $terms = $data->optionalFields('terms');
        $discount = $data->optionalInt('discount_taken');
        $issuedOn = $data->optionalString('issued_on');

        return Invoice::restore(
            $id,
            Customer::of($customer->string('reference'), $customer->string('name'), $customer->optionalString('email'), $customer->strings('address')),
            $currency,
            InvoiceStatus::tryFrom($data->string('status')) ?? throw InvalidInvoice::because('A stored invoice has an unknown status.'),
            array_map(static fn (Fields $line): InvoiceLine => InvoiceLine::of(
                $line->string('description'),
                $line->int('quantity'),
                Money::of($line->int('unit_price'), $currency),
                array_map(static fn (Fields $rate): TaxRate => TaxRate::of($rate->string('code'), $rate->int('ppm')), $line->list('taxes')),
                self::beneficiary($line->optionalFields('beneficiary')),
            ), $data->list('lines')),
            $data->optionalString('number'),
            null === $issuedOn ? null : self::day($issuedOn),
            $terms instanceof Fields ? self::terms($terms) : null,
            array_map(static fn (Fields $payment): Payment => Payment::of(
                $payment->string('reference'),
                Money::of($payment->int('amount'), $currency),
                self::day($payment->string('received_on')),
                $payment->string('method'),
            ), $data->list('payments')),
            null === $discount ? null : Money::of($discount, $currency),
            array_map(self::day(...), $data->strings('reminders')),
            $data->optionalString('void_reason'),
            $data->optionalBool('forgets_email_once_settled'),
        );
    }

    private static function beneficiary(?Fields $beneficiary): ?Beneficiary
    {
        return $beneficiary instanceof Fields ? Beneficiary::of($beneficiary->string('payee'), $beneficiary->string('rule')) : null;
    }

    private static function terms(Fields $terms): PaymentTerms
    {
        $net = PaymentTerms::net($terms->int('net_days'));
        $discount = $terms->int('discount_ppm');

        return 0 === $discount && 0 === $terms->int('discount_days') ? $net : $net->withEarlyPaymentDiscountOf($discount, $terms->int('discount_days'));
    }

    private static function day(string $day): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(self::DAY, $day, new DateTimeZone('UTC'));

        if (false === $date || $date->format(self::DAY) !== $day) {
            throw InvalidInvoice::because(\sprintf('"%s" is not a day.', $day));
        }

        return $date;
    }
}
