<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit;

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Symbology;
use Phil\Barcode\Tests\Support\Decoder;
use Phil\Barcode\TextSpan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Barcode::class)]
#[CoversClass(TextSpan::class)]
final class BarcodeTest extends TestCase
{
    public function testAnEan13WithItsCheckDigitOrWithout(): void
    {
        $code = Barcode::of(Symbology::Ean13, '400638133393');

        self::assertSame('4006381333931', $code->data);
        self::assertSame('4006381333931', Barcode::of(Symbology::Ean13, '4006381333931')->data);
        self::assertSame('4006381333931', Decoder::ean13($code->modules));
        self::assertSame(95, $code->width());
        self::assertSame('4006381333931', $code->text());
        self::assertSame('EAN-13 4006381333931', $code->description());
        self::assertSame(str_repeat('1', 3), substr($code->guards, 0, 3));
        self::assertSame('0', $code->guards[3]);
        self::assertSame('11111', substr($code->guards, 45, 5));
        self::assertSame('0', $code->guards[44]);
        self::assertSame('0', $code->guards[50]);
        self::assertSame('111', substr($code->guards, 92));
        self::assertSame('0', $code->guards[91]);
        self::assertSame(-6.0, $code->legend[0]->center);
        self::assertSame(6.5, $code->legend[1]->center);
        self::assertSame(41.5, $code->legend[6]->center);
        self::assertSame(53.5, $code->legend[7]->center);
        self::assertSame(88.5, $code->legend[12]->center);
        self::assertCount(13, $code->legend);
        self::assertFalse($code->legend[0]->above);
    }

    public function testAnEan8(): void
    {
        $code = Barcode::of(Symbology::Ean8, '9638507');

        self::assertSame('96385074', $code->data);
        self::assertSame('96385074', Decoder::ean8($code->modules));
        self::assertSame('11111', substr($code->guards, 31, 5));
        self::assertSame('111', substr($code->guards, 64));
        self::assertSame(6.5, $code->legend[0]->center);
        self::assertSame(27.5, $code->legend[3]->center);
        self::assertSame(39.5, $code->legend[4]->center);
        self::assertSame(60.5, $code->legend[7]->center);
        self::assertSame('EAN-8 96385074', $code->description());
    }

    public function testAUpcAShowsItsFirstAndLastDigitsOutside(): void
    {
        $code = Barcode::of(Symbology::UpcA, '03600029145');

        self::assertSame('036000291452', $code->data);
        self::assertSame('0036000291452', Decoder::ean13($code->modules));
        self::assertSame(str_repeat('1', 10), substr($code->guards, 0, 10));
        self::assertSame('0', $code->guards[10]);
        self::assertSame(str_repeat('1', 10), substr($code->guards, 85));
        self::assertSame('0', $code->guards[84]);
        self::assertSame(-5.0, $code->legend[0]->center);
        self::assertSame(13.5, $code->legend[1]->center);
        self::assertSame(41.5, $code->legend[5]->center);
        self::assertSame(53.5, $code->legend[6]->center);
        self::assertSame(81.5, $code->legend[10]->center);
        self::assertSame(100.0, $code->legend[11]->center);
        self::assertCount(12, $code->legend);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function upcE(): iterable
    {
        yield 'eight digits' => ['04252614'];
        yield 'seven digits' => ['0425261'];
        yield 'the UPC-A' => ['042100005264'];
    }

    #[DataProvider('upcE')]
    public function testAUpcE(string $data): void
    {
        $code = Barcode::of(Symbology::UpcE, $data);

        self::assertSame('04252614', $code->data);
        self::assertSame('425261', Decoder::upcE($code->modules)[0]);
        self::assertSame('111'.str_repeat('0', 42).'111111', $code->guards);
        self::assertSame(-5.0, $code->legend[0]->center);
        self::assertSame(6.5, $code->legend[1]->center);
        self::assertSame(41.5, $code->legend[6]->center);
        self::assertSame(55.0, $code->legend[7]->center);
    }

    public function testAUpcAWithoutAUpcEIsRefused(): void
    {
        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('one whose zeros a UPC-E can suppress');
        Barcode::of(Symbology::UpcE, '036000291452');
    }

    public function testABadUpcEIsRefused(): void
    {
        $this->expectException(InvalidBarcode::class);
        Barcode::of(Symbology::UpcE, '04252615');
    }

    public function testAnIsbnPrintsItsLineOverTheBars(): void
    {
        $ten = Barcode::of(Symbology::Isbn10, '0-306-40615-2');
        $thirteen = Barcode::of(Symbology::Isbn13, '0-306-40615-2');

        self::assertSame('9780306406157', $ten->data);
        self::assertSame('9780306406157', Decoder::ean13($ten->modules));
        self::assertSame('ISBN 0306406152', $ten->legend[0]->text);
        self::assertTrue($ten->legend[0]->above);
        self::assertSame(47.5, $ten->legend[0]->center);
        self::assertSame('ISBN 0306406152', $ten->text());
        self::assertSame('ISBN 0306406152', $ten->description());
        self::assertSame(Symbology::Isbn10, $ten->symbology);
        self::assertSame('ISBN 9780306406157', $thirteen->legend[0]->text);
        self::assertSame('ISBN 9780306406157', $thirteen->description());
        self::assertSame('ISBN 9791090636071', Barcode::of(Symbology::Isbn10, '9791090636071')->text());
    }

    public function testACode128(): void
    {
        $code = Barcode::of(Symbology::Code128, "Ab-12\t3");

        self::assertSame("Ab-12\t3", $code->data);
        self::assertSame("Ab-12\t3", Decoder::code128($code->modules)[0]);
        self::assertSame('Ab-12 3', $code->text());
        self::assertSame('Code 128 Ab-12 3', $code->description());
        self::assertSame(str_repeat('0', $code->width()), $code->guards);
        self::assertSame($code->width() / 2, $code->legend[0]->center);
        self::assertCount(1, $code->legend);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notCode128(): iterable
    {
        yield 'empty' => [''];
        yield 'beyond ASCII' => ['café'];
        yield 'too long' => [str_repeat('A', 129)];
    }

    #[DataProvider('notCode128')]
    public function testACode128HoldsOneTo128CharactersOfAscii(string $text): void
    {
        $this->expectException(InvalidBarcode::class);
        Barcode::of(Symbology::Code128, $text);
    }

    public function testTheLongestCode128(): void
    {
        self::assertSame(str_repeat('A', 128), Barcode::of(Symbology::Code128, str_repeat('A', 128))->data);
    }

    public function testAGs1128StartsWithFnc1AndShowsItsLegend(): void
    {
        $code = Barcode::of(Symbology::Gs1128, '(01)09506000134352(10)ABC123(17)261231');

        self::assertSame('0109506000134352'."10ABC123\x1D17261231", $code->data);
        self::assertSame("\x1D010950600013435210ABC123\x1D17261231", Decoder::code128($code->modules)[0]);
        self::assertSame('(01)09506000134352(10)ABC123(17)261231', $code->text());
        self::assertSame('GS1-128 (01)09506000134352(10)ABC123(17)261231', $code->description());
        self::assertSame(str_repeat('0', $code->width()), $code->guards);
        self::assertSame($code->width() / 2, $code->legend[0]->center);
        self::assertSame($code->data, Barcode::of(Symbology::Gs1128, $code->data)->data);
    }

    public function testAGs1128HoldsFortyEightCharacters(): void
    {
        self::assertSame(48, \strlen(Barcode::of(Symbology::Gs1128, '(01)09506000134352(21)'.str_repeat('A', 20).'(10)'.str_repeat('B', 7))->data));

        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('at most 48 characters');
        Barcode::of(Symbology::Gs1128, '(01)09506000134352(21)'.str_repeat('A', 20).'(10)'.str_repeat('B', 8));
    }

    /**
     * @return iterable<string, array{Symbology, string}>
     */
    public static function badDigits(): iterable
    {
        yield 'EAN-13 of eleven digits' => [Symbology::Ean13, '40063813339'];
        yield 'EAN-13 of fourteen digits' => [Symbology::Ean13, '40063813339312'];
        yield 'EAN-13 with a wrong check digit' => [Symbology::Ean13, '4006381333932'];
        yield 'EAN-13 with a letter' => [Symbology::Ean13, '400638133393A'];
        yield 'EAN-13 with a line feed' => [Symbology::Ean13, "400638133393\n"];
        yield 'EAN-8 of six digits' => [Symbology::Ean8, '963850'];
        yield 'UPC-A of ten digits' => [Symbology::UpcA, '0360002914'];
        yield 'UPC-A with a wrong check digit' => [Symbology::UpcA, '036000291453'];
    }

    #[DataProvider('badDigits')]
    public function testBadDigitsAreRefused(Symbology $symbology, string $data): void
    {
        $this->expectException(InvalidBarcode::class);
        Barcode::of($symbology, $data);
    }

    public function testTheMessagesSayWhatIsExpected(): void
    {
        try {
            Barcode::of(Symbology::Ean13, '40063813339');
            self::fail('Eleven digits were accepted.');
        } catch (InvalidBarcode $invalidBarcode) {
            self::assertSame('The EAN-13 must be 12 or 13 digits; got "40063813339".', $invalidBarcode->getMessage());
        }

        $this->expectExceptionMessageIsOrContains('The check digit of the EAN-13 "4006381333932" is wrong: 1 was expected.');
        Barcode::of(Symbology::Ean13, '4006381333932');
    }

    /**
     * @return iterable<string, array{Symbology, string, string}>
     */
    public static function guards(): iterable
    {
        yield 'EAN-13' => [Symbology::Ean13, '4006381333931', '111'.str_repeat('0', 42).'11111'.str_repeat('0', 42).'111'];
        yield 'EAN-8' => [Symbology::Ean8, '96385074', '111'.str_repeat('0', 28).'11111'.str_repeat('0', 28).'111'];
        yield 'UPC-A' => [Symbology::UpcA, '036000291452', str_repeat('1', 10).str_repeat('0', 35).'11111'.str_repeat('0', 35).str_repeat('1', 10)];
        yield 'UPC-E' => [Symbology::UpcE, '04252614', '111'.str_repeat('0', 42).'111111'];
    }

    #[DataProvider('guards')]
    public function testTheGuardsReachDownWhereTheStandardSays(Symbology $symbology, string $data, string $guards): void
    {
        $code = Barcode::of($symbology, $data);

        self::assertSame($guards, $code->guards);
        self::assertSame(\strlen($code->modules), \strlen($code->guards));
    }

    public function testTheDigitsSetOutsideAreTheFirstAndTheLast(): void
    {
        $upcA = Barcode::of(Symbology::UpcA, '123456789012');
        $upcE = Barcode::of(Symbology::UpcE, '01234565');

        self::assertSame(['1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2'], array_map(static fn (TextSpan $span): string => $span->text, $upcA->legend));
        self::assertSame(['0', '1', '2', '3', '4', '5', '6', '5'], array_map(static fn (TextSpan $span): string => $span->text, $upcE->legend));
    }

    public function testAUpcEIsReadBySevenOrTwelveCharacters(): void
    {
        foreach (["012345\n", '012345 '] as $data) {
            try {
                Barcode::of(Symbology::UpcE, $data);
                self::fail('"'.$data.'" was read as a UPC-E.');
            } catch (InvalidBarcode $invalidBarcode) {
                self::assertStringContainsString('UPC-E without its check digit', $invalidBarcode->getMessage());
            }
        }

        $this->expectExceptionMessageIsOrContains('The UPC-A must be twelve digits; got "01200000345A".');
        Barcode::of(Symbology::UpcE, '01200000345A');
    }

    public function testTheCheckDigitExpectedIsTheOneOfTheOtherDigits(): void
    {
        $this->expectExceptionMessageIsOrContains('The check digit of the UPC-A "036000291453" is wrong: 2 was expected.');
        Barcode::of(Symbology::UpcA, '036000291453');
    }

    public function testACode128IsAsciiFromItsFirstCharacterToItsLast(): void
    {
        foreach (["\u{e9}A", "A\u{e9}"] as $text) {
            try {
                Barcode::of(Symbology::Code128, $text);
                self::fail('"'.$text.'" was drawn.');
            } catch (InvalidBarcode $invalidBarcode) {
                self::assertStringStartsWith('The Code 128 text must be 1 to 128 characters of ASCII; got "', $invalidBarcode->getMessage());
            }
        }

        self::assertSame("A\nB", Barcode::of(Symbology::Code128, "A\nB")->data);
    }
}
