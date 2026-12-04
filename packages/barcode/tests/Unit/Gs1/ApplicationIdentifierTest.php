<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Gs1;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gs1\ApplicationIdentifier;
use Phil\Barcode\Gs1\ApplicationIdentifiers;
use Phil\Barcode\Gs1\Element;
use Phil\Barcode\Gs1\ValueFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(ApplicationIdentifier::class)]
#[CoversClass(ApplicationIdentifiers::class)]
final class ApplicationIdentifierTest extends TestCase
{
    protected function setUp(): void
    {
        // The table is built once per process: built again here, it is measured by the tests that cover it.
        new ReflectionProperty(ApplicationIdentifiers::class, 'all')->setValue(null, null);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function valid(): iterable
    {
        yield 'a GTIN' => ['01', '09506000134352'];
        yield 'an SSCC' => ['00', '106141411234567897'];
        yield 'a lot of one character' => ['10', 'A'];
        yield 'a lot of twenty characters with punctuation' => ['10', "AB-12/3.4_x(y)%&'*+,"];
        yield 'a date' => ['17', '261231'];
        yield 'a date ending in day 00' => ['15', '260200'];
        yield 'a date in January' => ['17', '260115'];
        yield 'a 29 February of a leap year' => ['11', '280229'];
        yield 'a time' => ['7003', '2612312359'];
        yield 'a weight' => ['3103', '001250'];
        yield 'an amount with its currency' => ['3912', '124999'];
        yield 'a country and a postal code' => ['421', '124H2X1Y4'];
        yield 'a GDTI with its serial' => ['253', '9506000000008ABC'];
        yield 'a GLN' => ['414', '9506000000008'];
        yield 'an ITIP' => ['8006', '095060001343520102'];
        yield 'an internal value of ninety characters' => ['99', '']; // filled in the test
    }

    #[DataProvider('valid')]
    public function testAValueOfTheFormatPasses(string $code, string $value): void
    {
        $identifier = ApplicationIdentifiers::find($code);
        self::assertInstanceOf(ApplicationIdentifier::class, $identifier);

        $value = '' === $value ? str_repeat('x', 90) : $value;
        $identifier->check($value);
        self::assertSame($value, new Element($code, $value)->value);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'a GTIN of thirteen digits' => ['01', '9506000134352', '14 characters'];
        yield 'a GTIN with a wrong check digit' => ['01', '09506000134353', '2 was expected'];
        yield 'a GTIN with a letter' => ['01', '0950600013435A', 'digits'];
        yield 'an empty lot' => ['10', '', '1 to 20 characters'];
        yield 'a lot of 21 characters' => ['10', str_repeat('A', 21), '1 to 20 characters'];
        yield 'a lot with a space' => ['10', 'AB 12', 'GS1 characters'];
        yield 'a lot with a hash' => ['10', 'AB#12', 'GS1 characters'];
        yield 'a lot with a letter outside ASCII' => ['10', 'ABé', 'GS1 characters'];
        yield 'a month 13' => ['17', '261301', 'YYMMDD'];
        yield 'a month 00' => ['17', '260001', 'YYMMDD'];
        yield 'a month 13 on day 00' => ['17', '261300', 'YYMMDD'];
        yield 'a month 00 on day 00' => ['17', '260000', 'YYMMDD'];
        yield 'a 29 February of 2002' => ['17', '020229', 'YYMMDD'];
        yield 'a day 32' => ['17', '260132', 'YYMMDD'];
        yield 'a 30 February' => ['17', '260230', 'YYMMDD'];
        yield 'a 29 February of a common year' => ['17', '270229', 'YYMMDD'];
        yield 'an hour 24' => ['7003', '2612312400', 'YYMMDDHHMM'];
        yield 'a minute 60' => ['7003', '2612312360', 'YYMMDDHHMM'];
        yield 'a time on day 00' => ['7003', '2612000000', 'YYMMDDHHMM'];
        yield 'a country of letters' => ['421', 'CAN12345', 'the first 3 digits'];
        yield 'a GDTI whose key is wrong' => ['253', '9506000000009ABC', '8 was expected'];
        yield 'an ITIP whose GTIN is wrong' => ['8006', '095060001343530102', '2 was expected'];
    }

    #[DataProvider('invalid')]
    public function testAValueOutOfTheFormatIsRefused(string $code, string $value, string $message): void
    {
        $identifier = ApplicationIdentifiers::find($code);
        self::assertInstanceOf(ApplicationIdentifier::class, $identifier);

        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains($message);
        $identifier->check($value);
    }

    public function testTheMessageNamesTheIdentifier(): void
    {
        $this->expectExceptionMessageIsOrContains('The value of (17) USE BY or EXPIRY must be 6 characters; got "2612".');
        $this->identifier('17')->check('2612');
    }

    public function testTheIdentifiersOfAPredefinedLengthNeedNoSeparator(): void
    {
        $predefined = [];

        foreach (ApplicationIdentifiers::all() as $identifier) {
            self::assertSame($identifier, ApplicationIdentifiers::find($identifier->code));

            if ($identifier->isPredefinedLength()) {
                $predefined[] = $identifier->code;
                self::assertSame($identifier->minLength, $identifier->maxLength, $identifier->code);
            }
        }

        self::assertContains('00', $predefined);
        self::assertContains('01', $predefined);
        self::assertContains('17', $predefined);
        self::assertContains('20', $predefined);
        self::assertContains('3103', $predefined);
        self::assertContains('410', $predefined);
        self::assertNotContains('10', $predefined);
        self::assertNotContains('7003', $predefined);
        self::assertNotContains('392', $predefined);
        self::assertNotContains('3920', $predefined);
    }

    public function testNoIdentifierStartsAnother(): void
    {
        $codes = array_map(static fn (ApplicationIdentifier $identifier): string => $identifier->code, ApplicationIdentifiers::all());
        self::assertCount(\count(array_unique($codes)), $codes);

        foreach ($codes as $a) {
            foreach ($codes as $b) {
                if ($a !== $b) {
                    self::assertFalse(str_starts_with($b, $a), $a.' starts '.$b);
                }
            }
        }
    }

    public function testTheIdentifierAtAnOffset(): void
    {
        self::assertSame('17', ApplicationIdentifiers::at('010950600013435217261231', 16)?->code);
        self::assertSame('3103', ApplicationIdentifiers::at('3103001250', 0)?->code);
        self::assertSame('7003', ApplicationIdentifiers::at('x7003', 1)?->code);
        self::assertSame('99', ApplicationIdentifiers::at('99', 0)?->code);
        self::assertNull(ApplicationIdentifiers::at('0195', 4));
        self::assertNull(ApplicationIdentifiers::at('8999', 0));
        self::assertNull(ApplicationIdentifiers::find('3106'));
        self::assertNull(ApplicationIdentifiers::find('3944'));
    }

    public function testTheTableOfMeasuresAndAmounts(): void
    {
        $weight = $this->identifier('3105');
        self::assertSame(5, $weight->decimals);
        self::assertSame('NET WEIGHT (kg)', $weight->title);
        self::assertSame(ValueFormat::Digits, $weight->format);
        self::assertSame(0, $this->identifier('3100')->decimals);
        self::assertSame(9, $this->identifier('3929')->decimals);
        self::assertSame(1, $this->identifier('3920')->minLength);
        self::assertSame(15, $this->identifier('3920')->maxLength);
        self::assertSame(4, $this->identifier('3932')->minLength);
        self::assertSame(18, $this->identifier('3932')->maxLength);
        self::assertSame(3, $this->identifier('3943')->decimals);
        self::assertSame(4, $this->identifier('3940')->maxLength);
        self::assertSame(90, $this->identifier('91')->maxLength);
        self::assertSame(90, $this->identifier('99')->maxLength);
        self::assertSame(30, $this->identifier('90')->maxLength);
        self::assertSame('GROSS WEIGHT (kg)', $this->identifier('3305')->title);
        self::assertSame('NET VOLUME (oz)', $this->identifier('3570')->title);
    }

    private function identifier(string $code): ApplicationIdentifier
    {
        $identifier = ApplicationIdentifiers::find($code);
        self::assertInstanceOf(ApplicationIdentifier::class, $identifier);

        return $identifier;
    }

    public function testTheMessageOfAValueOfANumberAndATextSaysItsDigits(): void
    {
        $this->expectExceptionMessageIsOrContains('The value of (421) SHIP TO POST must be GS1 characters, the first 3 digits; got "CAN12345".');
        $this->identifier('421')->check('CAN12345');
    }

    public function testTheMessageOfAValueOfTextSaysItsCharacters(): void
    {
        $this->expectExceptionMessageIsOrContains('The value of (10) BATCH/LOT must be GS1 characters; got "AB 12".');
        $this->identifier('10')->check('AB 12');
    }
}
