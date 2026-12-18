<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotFound;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotSent;
use Phil\InvoicingBundle\Domain\Exception\InvoicingExceptionInterface;
use Phil\InvoicingBundle\Domain\ValueObject\Beneficiary;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\Day;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\Text;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(Beneficiary::class)]
#[CoversClass(Customer::class)]
#[CoversClass(Day::class)]
#[CoversClass(InvoiceLine::class)]
#[CoversClass(Payment::class)]
#[CoversClass(PaymentTerms::class)]
#[CoversClass(Text::class)]
#[CoversClass(InvalidInvoice::class)]
#[CoversClass(InvoiceNotFound::class)]
#[CoversClass(InvoiceNotSent::class)]
final class ValuesTest extends TestCase
{
    public function testACustomerIsCopiedTrimmed(): void
    {
        $customer = Customer::of('C-1', '  Ann Example  ', 'ann@example.org', [' 1 Main Street ', 'Québec QC']);

        self::assertSame('C-1', $customer->reference);
        self::assertSame('Ann Example', $customer->name);
        self::assertSame('ann@example.org', $customer->email);
        self::assertSame(['1 Main Street', 'Québec QC'], $customer->address);

        $plain = Customer::of('C-2', 'Bob');
        self::assertNull($plain->email);
        self::assertSame([], $plain->address);
    }

    /**
     * @param list<string> $address
     */
    #[TestWith(['C 1', 'Ann', null, [], 'A customer reference is 1 to 64 visible ASCII characters.'])]
    #[TestWith(["C-1\n", 'Ann', null, [], 'A customer reference is 1 to 64 visible ASCII characters.'])]
    #[TestWith(['', 'Ann', null, [], 'A customer reference is 1 to 64 visible ASCII characters.'])]
    #[TestWith(['C-1', '   ', null, [], 'A customer name holds 1 to 200 characters, without control characters.'])]
    #[TestWith(['C-1', "Ann\nExample", null, [], 'A customer name holds 1 to 200 characters, without control characters.'])]
    #[TestWith(['C-1', 'Ann', 'not an address', [], '"not an address" is not an email address.'])]
    #[TestWith(['C-1', 'Ann', null, ['1', '2', '3', '4', '5', '6', '7'], 'An address holds up to 6 lines.'])]
    #[TestWith(['C-1', 'Ann', null, ["1\t2"], 'An address line holds 1 to 200 characters, without control characters.'])]
    public function testACustomerIsRefused(string $reference, string $name, ?string $email, array $address, string $message): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs($message);

        Customer::of($reference, $name, $email, $address);
    }

    public function testTheLimitsOfACustomer(): void
    {
        $long = str_repeat('a', 64 - \strlen('@example.org')).'@example.org';
        $customer = Customer::of(str_repeat('R', 64), str_repeat('é', 200), $long, ['1', '2', '3', '4', '5', '6']);

        self::assertSame(200, mb_strlen($customer->name));
        self::assertCount(6, $customer->address);

        $this->expectException(InvalidInvoice::class);
        Customer::of(str_repeat('R', 65), 'Ann');
    }

    public function testAnEmailAddressOfMoreThan254CharactersIsRefused(): void
    {
        $address = str_repeat('a', 63).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 59).'.org';
        self::assertSame(255, \strlen($address));
        self::assertSame(substr($address, 1), Customer::of('C-1', 'Ann', substr($address, 1))->email);

        $this->expectException(InvalidInvoice::class);
        Customer::of('C-1', 'Ann', $address);
    }

    public function testANameOfMoreThan200CharactersIsRefused(): void
    {
        $this->expectException(InvalidInvoice::class);
        Customer::of('C-1', str_repeat('é', 201));
    }

    public function testATextThatIsNotUtf8IsRefused(): void
    {
        $this->expectException(InvalidInvoice::class);
        Text::printable("\xFF", 10, 'A text');
    }

    public function testALineIsTotalledAndTaxed(): void
    {
        $cad = Currency::of('CAD');
        $line = InvoiceLine::of(' Consulting ', 3, Money::of(10_000, $cad), [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')]);

        self::assertSame('Consulting', $line->description);
        self::assertSame(3, $line->quantity);
        self::assertSame(30_000, $line->subtotal()->minorUnits);
        self::assertSame(1_500, $line->taxes()->line('GST')?->amount->minorUnits);
        self::assertSame(2_993, $line->taxes()->line('QST')?->amount->minorUnits);
        self::assertSame(34_493, $line->taxes()->totalWithTax()->minorUnits);
        self::assertSame([], InvoiceLine::of('Free', 1, Money::of(0, $cad))->taxRates);
        self::assertNull($line->beneficiary);
    }

    public function testALineKeepsWhoItIsSoldForAndTheRuleAgreedWithThem(): void
    {
        $beneficiary = Beneficiary::of(' author-ann ', ' commission 300000 ppm ');
        $line = InvoiceLine::of('Book', 1, Money::of(2_000, Currency::of('CAD')), [], $beneficiary);

        self::assertSame($beneficiary, $line->beneficiary);
        self::assertSame(['author-ann', 'commission 300000 ppm'], [$beneficiary->payee, $beneficiary->rule]);
        self::assertSame(64, mb_strlen(Beneficiary::of(str_repeat('é', 64), str_repeat('r', 200))->payee));
        self::assertSame(200, mb_strlen(Beneficiary::of('a', str_repeat('r', 200))->rule));
    }

    #[TestWith(['', 'share', 'A beneficiary holds 1 to 64 characters, without control characters.'])]
    #[TestWith(['xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'share', 'A beneficiary holds 1 to 64 characters, without control characters.'])]
    #[TestWith(['ann', " \t ", "A beneficiary's rule holds 1 to 200 characters, without control characters."])]
    public function testABeneficiaryIsRefused(string $payee, string $rule, string $message): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs($message);

        Beneficiary::of($payee, $rule);
    }

    public function testARuleOfMoreThan200CharactersIsRefused(): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs("A beneficiary's rule holds 1 to 200 characters, without control characters.");

        Beneficiary::of('ann', str_repeat('r', 201));
    }

    #[TestWith([0])]
    #[TestWith([1_000_001])]
    public function testAQuantityOutOfRangeIsRefused(int $quantity): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('A quantity is 1 to 1000000.');

        InvoiceLine::of('Thing', $quantity, Money::of(1, Currency::of('CAD')));
    }

    public function testTheLimitsOfALine(): void
    {
        $line = InvoiceLine::of(str_repeat('x', 500), InvoiceLine::MAX_QUANTITY, Money::of(1, Currency::of('CAD')));

        self::assertSame(1_000_000, $line->subtotal()->minorUnits);
        self::assertSame(1, InvoiceLine::of('x', 1, Money::of(1, Currency::of('CAD')))->quantity);

        $this->expectException(InvalidInvoice::class);
        InvoiceLine::of(str_repeat('x', 501), 1, Money::of(1, Currency::of('CAD')));
    }

    public function testARateGivenTwiceIsRefusedOnTheLine(): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageMatches('/GST/');

        InvoiceLine::of('Thing', 1, Money::of(100, Currency::of('CAD')), [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('GST', '5')]);
    }

    public function testASubtotalOutOfRangeIsRefusedOnTheLine(): void
    {
        $this->expectException(InvalidInvoice::class);

        InvoiceLine::of('Thing', 1_000_000, Money::of(intdiv(\PHP_INT_MAX, 100), Currency::of('CAD')));
    }

    public function testNetTerms(): void
    {
        $terms = PaymentTerms::net(30);
        $issued = new DateTimeImmutable('2026-12-01 UTC');

        self::assertSame(30, $terms->netDays);
        self::assertFalse($terms->hasEarlyPaymentDiscount());
        self::assertSame('2026-12-31', $terms->dueOn($issued)->format('Y-m-d'));
        self::assertNull($terms->discountUntil($issued));
        self::assertTrue(Money::zero(Currency::of('CAD'))->equals($terms->discountOn(Money::of(10_000, Currency::of('CAD')))));
        self::assertSame('2026-12-01', PaymentTerms::net(0)->dueOn($issued)->format('Y-m-d'));
        self::assertSame(365, PaymentTerms::net(365)->netDays);
        self::assertEquals($terms, PaymentTerms::of(30));
    }

    #[TestWith([-1])]
    #[TestWith([366])]
    public function testNetDaysOutOfRangeAreRefused(int $days): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('An invoice falls due 0 to 365 days after its issue.');

        PaymentTerms::net($days);
    }

    public function testAnEarlyPaymentDiscount(): void
    {
        $terms = PaymentTerms::of(30, '2', 10);
        $issued = new DateTimeImmutable('2026-12-01 UTC');
        $cad = Currency::of('CAD');

        self::assertTrue($terms->hasEarlyPaymentDiscount());
        self::assertSame(20_000, $terms->discountPartsPerMillion);
        self::assertSame(10, $terms->discountDays);
        self::assertSame('2', $terms->discountPercent());
        self::assertSame('1.5', PaymentTerms::net(30)->withEarlyPaymentDiscount('1.5', 0)->discountPercent());
        self::assertSame('2026-12-11', $terms->discountUntil($issued)?->format('Y-m-d'));
        self::assertSame(230, $terms->discountOn(Money::of(11_499, $cad))->minorUnits, 'Rounded to the nearest: 229.98 cents.');
        self::assertSame(200, $terms->discountOn(Money::of(10_001, $cad))->minorUnits, 'Rounded to the nearest: 200.02 cents.');
        self::assertSame(29, PaymentTerms::net(30)->withEarlyPaymentDiscountOf(1, 29)->discountDays);
        self::assertSame([30, 0, 0], [PaymentTerms::net(30)->netDays, PaymentTerms::net(30)->discountPartsPerMillion, PaymentTerms::net(30)->discountDays]);
        self::assertSame([30, 20_000, 0], [PaymentTerms::of(30, '2')->netDays, PaymentTerms::of(30, '2')->discountPartsPerMillion, PaymentTerms::of(30, '2')->discountDays]);
        self::assertSame(999_999, PaymentTerms::net(30)->withEarlyPaymentDiscountOf(999_999, 1)->discountPartsPerMillion);
    }

    #[TestWith([0, 10, 'An early payment discount is above 0 % and below 100 %.'])]
    #[TestWith([1_000_000, 10, 'An early payment discount is above 0 % and below 100 %.'])]
    #[TestWith([20_000, -1, 'The period of an early payment discount ends before the invoice falls due.'])]
    #[TestWith([20_000, 30, 'The period of an early payment discount ends before the invoice falls due.'])]
    public function testADiscountIsRefused(int $partsPerMillion, int $days, string $message): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs($message);

        PaymentTerms::net(30)->withEarlyPaymentDiscountOf($partsPerMillion, $days);
    }

    public function testADiscountThatIsNotAPercentageIsRefused(): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('"two" is not a percentage: up to three digits and four decimals.');

        PaymentTerms::of(30, 'two', 10);
    }

    public function testAPayment(): void
    {
        $payment = Payment::of('ch_1', Money::of(500, Currency::of('CAD')), new DateTimeImmutable('2026-12-03 23:30', new DateTimeZone('America/Toronto')), 'card');

        self::assertSame('ch_1', $payment->reference);
        self::assertSame(500, $payment->amount->minorUnits);
        self::assertSame('2026-12-03T00:00:00+00:00', $payment->receivedOn->format(\DATE_ATOM), 'The day it fell on where it was received.');
        self::assertSame('card', $payment->method);
        self::assertSame('a', Payment::of('x', Money::of(1, Currency::of('CAD')), new DateTimeImmutable(), 'a')->method);
        self::assertSame(str_repeat('a', 32), Payment::of('x', Money::of(1, Currency::of('CAD')), new DateTimeImmutable(), str_repeat('a', 32))->method);
    }

    #[TestWith(['ch_1', 0, 'card', 'A payment is above zero.'])]
    #[TestWith(['ch_1', -1, 'card', 'A payment is above zero.'])]
    #[TestWith(['ch 1', 1, 'card', 'A payment reference is 1 to 64 visible ASCII characters.'])]
    #[TestWith(['ch_1', 1, 'Card', 'A payment method is up to 32 lowercase letters, digits, "_" or "-", starting with a letter.'])]
    #[TestWith(['ch_1', 1, '1card', 'A payment method is up to 32 lowercase letters, digits, "_" or "-", starting with a letter.'])]
    #[TestWith(['ch_1', 1, "card\n", 'A payment method is up to 32 lowercase letters, digits, "_" or "-", starting with a letter.'])]
    #[TestWith(['ch_1', 1, 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'A payment method is up to 32 lowercase letters, digits, "_" or "-", starting with a letter.'])]
    public function testAPaymentIsRefused(string $reference, int $amount, string $method, string $message): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs($message);

        Payment::of($reference, Money::of($amount, Currency::of('CAD')), new DateTimeImmutable(), $method);
    }

    public function testDaysBetween(): void
    {
        self::assertSame(1, Day::between(new DateTimeImmutable('2026-12-01 23:59 UTC'), new DateTimeImmutable('2026-12-02 00:01 UTC')));
        self::assertSame(-2, Day::between(new DateTimeImmutable('2026-12-03 UTC'), new DateTimeImmutable('2026-12-01 UTC')));
        self::assertSame(0, Day::between(new DateTimeImmutable('2026-12-03 01:00 UTC'), new DateTimeImmutable('2026-12-03 22:00 UTC')));
        self::assertSame(31, Day::between(new DateTimeImmutable('2026-03-01', new DateTimeZone('America/Toronto')), new DateTimeImmutable('2026-04-01', new DateTimeZone('America/Toronto'))), 'A change of hour is not a day.');
    }

    public function testTheExceptions(): void
    {
        self::assertInstanceOf(InvoicingExceptionInterface::class, InvalidInvoice::because('x'));
        self::assertSame('No invoice has the identifier "I-1".', InvoiceNotFound::withId('I-1')->getMessage());
        self::assertInstanceOf(InvoicingExceptionInterface::class, InvoiceNotFound::withId('I-1'));
        $previous = new RuntimeException('down');
        $notSent = InvoiceNotSent::because('Mail is down.', $previous);
        self::assertSame('Mail is down.', $notSent->getMessage());
        self::assertSame($previous, $notSent->getPrevious());
        self::assertInstanceOf(InvoicingExceptionInterface::class, $notSent);
        self::assertSame('No sender is configured: name an InvoiceSender service under phil_invoicing.sender.', InvoiceNotSent::noSender()->getMessage());
    }
}
