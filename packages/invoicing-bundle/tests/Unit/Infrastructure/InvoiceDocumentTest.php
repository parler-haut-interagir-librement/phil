<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\ValueObject\Beneficiary;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Infrastructure\Storage\Fields;
use Phil\InvoicingBundle\Infrastructure\Storage\InvoiceDocument;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvoiceDocument::class)]
#[CoversClass(Fields::class)]
final class InvoiceDocumentTest extends TestCase
{
    public function testAnInvoiceIsWrittenAndReadBack(): void
    {
        $invoice = $this->settled();
        $document = InvoiceDocument::encode($invoice);

        self::assertSame(
            '{"customer":{"reference":"C-1","name":"Anne Été","email":"ann@example.org","address":["1/2 rue Principale"]},"currency":"CAD","status":"paid",'
            .'"lines":[{"description":"Conseil","quantity":2,"unit_price":5000,"taxes":[{"code":"GST","ppm":50000},{"code":"QST","ppm":99750}]}],'
            .'"number":"INV-1","issued_on":"2026-12-01","terms":{"net_days":30,"discount_ppm":20000,"discount_days":10},'
            .'"payments":[{"reference":"p1","amount":5000,"received_on":"2026-12-03","method":"card"},{"reference":"p2","amount":6268,"received_on":"2026-12-10","method":"transfer"}],'
            .'"discount_taken":230,"reminders":[],"void_reason":null}',
            $document,
        );
        self::assertEquals($invoice, InvoiceDocument::decode('I-1', $document));
    }

    public function testEveryStateIsReadBack(): void
    {
        $draft = Invoice::draft('I-1', Customer::of('C-1', 'Ann'), Currency::of('CAD'));
        self::assertEquals($draft, InvoiceDocument::decode('I-1', InvoiceDocument::encode($draft)));

        $draft->addLine(InvoiceLine::of('Thing', 1, Money::of(1_000, Currency::of('CAD'))));
        $draft->issue('INV-2', new DateTimeImmutable('2026-12-01'), PaymentTerms::net(30));
        $draft->recordReminder(new DateTimeImmutable('2027-01-01'));
        self::assertEquals($draft, InvoiceDocument::decode('I-1', InvoiceDocument::encode($draft)));

        $draft->void('Wrong customer');
        self::assertEquals($draft, InvoiceDocument::decode('I-1', InvoiceDocument::encode($draft)));
    }

    public function testTheBeneficiaryOfALineIsWrittenAndReadBack(): void
    {
        $cad = Currency::of('CAD');
        $invoice = Invoice::draft('I-1', Customer::of('C-1', 'Ann'), $cad);
        $invoice->addLine(InvoiceLine::of('Book', 1, Money::of(2_000, $cad), [], Beneficiary::of('author-ann', 'share 15.00 CAD a unit')));
        $invoice->addLine(InvoiceLine::of('Book', 1, Money::of(2_000, $cad)));

        $document = InvoiceDocument::encode($invoice);

        self::assertStringContainsString(
            '"lines":[{"description":"Book","quantity":1,"unit_price":2000,"taxes":[],"beneficiary":{"payee":"author-ann","rule":"share 15.00 CAD a unit"}},'
            .'{"description":"Book","quantity":1,"unit_price":2000,"taxes":[]}]',
            $document,
        );
        self::assertEquals($invoice, InvoiceDocument::decode('I-1', $document));
        self::assertNull(InvoiceDocument::decode('I-1', str_replace('"taxes":[]}]', '"taxes":[],"beneficiary":null}]', $document))->lines()[1]->beneficiary);
    }

    public function testAnEmailAddressToForgetIsWrittenAndReadBack(): void
    {
        $invoice = Invoice::draft('I-1', Customer::of('C-1', 'Ann', 'ann@example.org'), Currency::of('CAD'));
        $invoice->addLine(InvoiceLine::of('Thing', 1, Money::of(1_000, Currency::of('CAD'))));
        $invoice->issue('INV-2', new DateTimeImmutable('2026-12-01'), PaymentTerms::net(30));
        $invoice->forgetEmail();

        $document = InvoiceDocument::encode($invoice);
        self::assertStringEndsWith('"void_reason":null,"forgets_email_once_settled":true}', $document);
        self::assertEquals($invoice, InvoiceDocument::decode('I-1', $document));
        self::assertFalse(InvoiceDocument::decode('I-1', str_replace('settled":true', 'settled":false', $document))->forgetsEmailOnceSettled());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $valid = json_decode(InvoiceDocument::encode(new self('valid')->settled()), true);
        \assert(\is_array($valid));
        $with = static fn (array $changes): string => (string) json_encode(array_replace_recursive($valid, $changes));

        yield 'not JSON' => ['{', 'A stored invoice is not JSON: Syntax error'];
        yield 'too deep' => [str_repeat('[', 8).str_repeat(']', 8), 'A stored invoice is not JSON: Maximum stack depth exceeded'];
        yield 'as deep as it may be' => [str_repeat('[', 7).str_repeat(']', 7), 'The invoice of a stored invoice is not an object.'];
        yield 'a list' => ['[1]', 'The invoice of a stored invoice is not an object.'];
        yield 'a string' => ['"x"', 'The invoice of a stored invoice is not an object.'];
        yield 'no currency' => ['{}', 'The invoice.currency of a stored invoice is not a string.'];
        yield 'an unknown currency' => [$with(['currency' => 'XXZ']), '"XXZ" is not a known ISO 4217 currency code.'];
        yield 'a customer that is not an object' => [$with(['customer' => 'C-1']), 'The invoice.customer of a stored invoice is not an object.'];
        yield 'a customer without a name' => [$with(['customer' => ['name' => null]]), 'The invoice.customer.name of a stored invoice is not a string.'];
        yield 'an email that is not a string' => [$with(['customer' => ['email' => 5]]), 'The invoice.customer.email of a stored invoice is not a string or null.'];
        yield 'an address that is not a list' => [$with(['customer' => ['address' => ['a' => 'x']]]), 'The invoice.customer.address of a stored invoice is not a list.'];
        yield 'an address line that is not a string' => [$with(['customer' => ['address' => [5]]]), 'The invoice.customer.address of a stored invoice is not a list of strings.'];
        yield 'an email to forget that is not a boolean' => [$with(['forgets_email_once_settled' => 1]), 'The invoice.forgets_email_once_settled of a stored invoice is not a boolean.'];
        yield 'an unknown status' => [$with(['status' => 'sent']), 'A stored invoice has an unknown status.'];
        yield 'lines that are not a list' => [$with(['lines' => 'x']), 'The invoice.lines of a stored invoice is not a list.'];
        yield 'a line that is not an object' => [$with(['lines' => ['x']]), 'The invoice.lines of a stored invoice is not an object.'];
        yield 'a quantity that is not an integer' => [$with(['lines' => [['quantity' => '2']]]), 'The invoice.lines.quantity of a stored invoice is not an integer or null.'];
        yield 'a quantity missing' => [$with(['lines' => [['quantity' => null]]]), 'The invoice.lines.quantity of a stored invoice is not an integer.'];
        yield 'a rate refused' => [$with(['lines' => [['taxes' => [['ppm' => 2_000_000]]]]]), 'A tax rate lies between 0 and 1000000 parts per million; 2000000 does not.'];
        yield 'a beneficiary that is not an object' => [$with(['lines' => [['beneficiary' => 'ann']]]), 'The invoice.lines.beneficiary of a stored invoice is not an object.'];
        yield 'a beneficiary without a rule' => [$with(['lines' => [['beneficiary' => ['payee' => 'ann']]]]), 'The invoice.lines.beneficiary.rule of a stored invoice is not a string.'];
        yield 'a beneficiary without a payee' => [$with(['lines' => [['beneficiary' => ['rule' => 'x']]]]), 'The invoice.lines.beneficiary.payee of a stored invoice is not a string.'];
        yield 'a beneficiary refused' => [$with(['lines' => [['beneficiary' => ['payee' => '', 'rule' => 'x']]]]), 'A beneficiary holds 1 to 64 characters, without control characters.'];
        yield 'a number that is not a string' => [$with(['number' => 1]), 'The invoice.number of a stored invoice is not a string or null.'];
        yield 'a day that is not one' => [$with(['issued_on' => '2026-02-30']), '"2026-02-30" is not a day.'];
        yield 'a day of another form' => [$with(['issued_on' => '1/12/2026']), '"1/12/2026" is not a day.'];
        yield 'terms that are not an object' => [$with(['terms' => 'net 30']), 'The invoice.terms of a stored invoice is not an object.'];
        yield 'a discount without its period' => [$with(['terms' => ['discount_days' => 30]]), 'The period of an early payment discount ends before the invoice falls due.'];
        yield 'a payment amount refused' => [$with(['payments' => [['amount' => 0]]]), 'A payment is above zero.'];
        yield 'a discount of another amount' => [$with(['discount_taken' => 1]), 'A discount is taken by the payment that settles the invoice within its period.'];
        yield 'a discount that is not an integer' => [$with(['discount_taken' => 1.5]), 'The invoice.discount_taken of a stored invoice is not an integer or null.'];
        yield 'a reminder that is not a day' => [$with(['reminders' => ['tomorrow']]), '"tomorrow" is not a day.'];
        yield 'a reason that is not a string' => [$with(['void_reason' => false]), 'The invoice.void_reason of a stored invoice is not a string or null.'];
    }

    #[DataProvider('refused')]
    public function testADocumentIsRefused(string $document, string $message): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs($message);

        InvoiceDocument::decode('I-1', $document);
    }

    public function testDiscountTermsWithoutADiscountAreRefused(): void
    {
        $valid = json_decode(InvoiceDocument::encode($this->settled()), true);
        \assert(\is_array($valid));
        $valid['terms'] = ['net_days' => 30, 'discount_ppm' => 0, 'discount_days' => 10];

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('An early payment discount is above 0 % and below 100 %.');

        InvoiceDocument::decode('I-1', (string) json_encode($valid));
    }

    /**
     * Paid within the discount period: 100.00 plus GST and QST, 114.98 less 2 %.
     */
    private function settled(): Invoice
    {
        $cad = Currency::of('CAD');
        $invoice = Invoice::draft('I-1', Customer::of('C-1', 'Anne Été', 'ann@example.org', ['1/2 rue Principale']), $cad);
        $invoice->addLine(InvoiceLine::of('Conseil', 2, Money::of(5_000, $cad), [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')]));
        $invoice->issue('INV-1', new DateTimeImmutable('2026-12-01'), PaymentTerms::of(30, '2', 10));
        $invoice->recordPayment(Payment::of('p1', Money::of(5_000, $cad), new DateTimeImmutable('2026-12-03'), 'card'));
        $invoice->recordPayment(Payment::of('p2', Money::of(6_268, $cad), new DateTimeImmutable('2026-12-10'), 'transfer'));

        return $invoice;
    }
}
