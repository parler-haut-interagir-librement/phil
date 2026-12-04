<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Scanner;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Scanner\Scan;
use Phil\Barcode\Scanner\ScannerInput;
use Phil\Barcode\Symbology;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScannerInput::class)]
#[CoversClass(Scan::class)]
final class ScannerInputTest extends TestCase
{
    /**
     * @return iterable<string, array{string, Symbology, string|null}>
     */
    public static function guessed(): iterable
    {
        yield 'an EAN-13' => ['4006381333931', Symbology::Ean13, '04006381333931'];
        yield 'a UPC-A' => ['036000291452', Symbology::UpcA, '00036000291452'];
        yield 'an EAN-8' => ['96385074', Symbology::Ean8, '00000096385074'];
        yield 'a UPC-E' => ['04252614', Symbology::UpcE, '00042100005264'];
        yield 'an ISBN-13' => ['9780306406157', Symbology::Isbn13, '09780306406157'];
        yield 'an ISBN-13 of 979' => ['9791090636071', Symbology::Isbn13, '09791090636071'];
        yield 'an ISMN is no ISBN' => ['9790260000438', Symbology::Ean13, '09790260000438'];
        yield 'an ISBN-10' => ['0306406152', Symbology::Isbn10, '09780306406157'];
        yield 'an ISBN-10 ending with X' => ['080442957X', Symbology::Isbn10, '09780804429573'];
        yield 'digits with a wrong check digit' => ['4006381333932', Symbology::Code128, null];
        yield 'eight digits that are neither' => ['96385075', Symbology::Code128, null];
        yield 'ten digits that are no ISBN' => ['0306406153', Symbology::Code128, null];
        yield 'text' => ['PHIL-42', Symbology::Code128, null];
        yield 'a GS1 legend' => ['(01)09506000134352(10)A1', Symbology::Gs1128, '09506000134352'];
        yield 'a GS1 element string' => ['0109506000134352'."10A1\x1D21S", Symbology::Gs1128, '09506000134352'];
        yield 'brackets that are no GS1' => ['(note) 12', Symbology::Code128, null];
    }

    #[DataProvider('guessed')]
    public function testTheSymbologyIsReadFromTheCode(string $raw, Symbology $symbology, ?string $gtin): void
    {
        $scan = new ScannerInput()->read($raw);

        self::assertSame($symbology, $scan->symbology);
        self::assertSame($gtin, $scan->gtin?->value);
        self::assertSame($raw, $scan->raw);
        self::assertNull($scan->identifier);
    }

    public function testTheUpcEKeepsWhatWasRead(): void
    {
        $scan = new ScannerInput()->read('04252614');

        self::assertSame('04252614', $scan->code);
        self::assertSame('04252614', $scan->gtin?->scanned);
    }

    public function testAnIsbnCarriesItsIsbn(): void
    {
        self::assertSame('0306406152', new ScannerInput()->read('0306406152')->isbn?->entered);
        self::assertSame('9780306406157', new ScannerInput()->read('9780306406157')->isbn?->isbn13);
        self::assertNull(new ScannerInput()->read('4006381333931')->isbn);
    }

    public function testTheGs1ElementsOfALegendAreSentAsData(): void
    {
        $scan = new ScannerInput()->read('(01)09506000134352(10)A1(17)261231');

        self::assertSame('0109506000134352'."10A1\x1D17261231", $scan->code);
        self::assertSame('A1', $scan->elements?->get('10'));
    }

    public function testADigitalLinkIsReadFromAQrCode(): void
    {
        $scan = new ScannerInput()->read('https://id.gs1.org/01/09506000134352/10/LOT1');

        self::assertNull($scan->symbology);
        self::assertSame('09506000134352', $scan->gtin?->value);
        self::assertSame('LOT1', $scan->elements?->get('10'));
        self::assertSame(Symbology::Code128, new ScannerInput()->read('https://example.com/about')->symbology);
    }

    public function testThePrefixSuffixAndStandInAreTakenOff(): void
    {
        $input = new ScannerInput('@@', "\r", '~');
        $scan = $input->read('@@0109506000134352'."10A1~21S\r");

        self::assertSame(Symbology::Gs1128, $scan->symbology);
        self::assertSame('0109506000134352'."10A1\x1D21S", $scan->code);
        self::assertSame('S', $scan->elements?->get('21'));
        self::assertSame('4006381333931', $input->read("4006381333931\r")->code);
        self::assertSame('4006381333931', $input->read('@@4006381333931')->code);
        self::assertSame('x@@', $input->read("x@@\r")->code);
    }

    /**
     * @return iterable<string, array{string, Symbology|null, string}>
     */
    public static function announced(): iterable
    {
        yield 'EAN-13' => [']E04006381333931', Symbology::Ean13, ']E0'];
        yield 'UPC-A sent as thirteen digits' => [']E00036000291452', Symbology::Ean13, ']E0'];
        yield 'UPC-E' => [']E004252614', Symbology::UpcE, ']E0'];
        yield 'EAN-8' => [']E496385074', Symbology::Ean8, ']E4'];
        yield 'an ISBN' => [']E09780306406157', Symbology::Isbn13, ']E0'];
        yield 'Code 128' => [']C04006381333932', Symbology::Code128, ']C0'];
        yield 'GS1-128' => [']C1010950600013435210A1', Symbology::Gs1128, ']C1'];
        yield 'GS1 Data Matrix' => [']d2010950600013435210A1', null, ']d2'];
        yield 'GS1 QR code' => [']Q3010950600013435210A1', null, ']Q3'];
        yield 'a QR code of a Digital Link' => [']Q1https://example.com/01/09506000134352', null, ']Q1'];
        yield 'a QR code of text' => [']Q1hello', null, ']Q1'];
        yield 'a QR code of digits' => [']Q14006381333931', null, ']Q1'];
    }

    #[DataProvider('announced')]
    public function testTheAimIdentifierSaysTheSymbology(string $raw, ?Symbology $symbology, string $identifier): void
    {
        $scan = new ScannerInput()->read($raw);

        self::assertSame($symbology, $scan->symbology);
        self::assertSame($identifier, $scan->identifier);
        self::assertSame(substr($raw, 3), $scan->code);
    }

    public function testAnnouncedGs1CarriesItsElements(): void
    {
        self::assertSame('09506000134352', new ScannerInput()->read(']d2010950600013435210A1')->gtin?->value);
        self::assertSame('A1', new ScannerInput()->read(']C1010950600013435210A1')->elements?->get('10'));
        self::assertSame('09506000134352', new ScannerInput()->read(']Q1https://example.com/01/09506000134352')->gtin?->value);
        self::assertNull(new ScannerInput()->read(']Q14006381333931')->gtin);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'the prefix alone' => ['@@'];
        yield 'beyond ASCII' => ['café'];
        yield 'an AIM identifier alone' => [']E0'];
        yield 'an EAN announced with a wrong check digit' => [']E04006381333932'];
        yield 'an EAN announced with letters' => [']E0ABC'];
        yield 'an EAN announced with eight wrong digits' => [']E096385075'];
        yield 'a GS1-128 announced that is no GS1' => [']C1hello'];
        yield 'too long' => [str_repeat('1', 513)];
    }

    #[DataProvider('refused')]
    public function testWhatCannotBeReadIsRefused(string $raw): void
    {
        $this->expectException(InvalidBarcode::class);
        new ScannerInput('@@')->read($raw);
    }

    public function testTheLongestTextIsRead(): void
    {
        self::assertSame(512, \strlen(new ScannerInput()->read(str_repeat('A', 512))->code));
    }

    public function testTheSettingsAreBounded(): void
    {
        $cases = 0;
        $refused = 0;

        foreach ([
            static fn (): ScannerInput => new ScannerInput(str_repeat('x', 17)),
            static fn (): ScannerInput => new ScannerInput('', str_repeat('x', 17)),
            static fn (): ScannerInput => new ScannerInput('', '', ''),
            static fn (): ScannerInput => new ScannerInput('', '', '~~~~~'),
            static fn (): ScannerInput => new ScannerInput('', '', 'G'),
            static fn (): ScannerInput => new ScannerInput('', '', '1'),
        ] as $build) {
            ++$cases;

            try {
                $build();
            } catch (InvalidOption) {
                ++$refused;
            }
        }

        self::assertSame($cases, $refused);

        self::assertSame('A', new ScannerInput(str_repeat('x', 16), str_repeat('y', 16), '^]~~')->read(str_repeat('x', 16).'A'.str_repeat('y', 16))->code);
    }

    public function testTheMessagesSayTheLimits(): void
    {
        $messages = [];

        foreach ([
            static fn (): ScannerInput => new ScannerInput(str_repeat('x', 17)),
            static fn (): ScannerInput => new ScannerInput('', str_repeat('x', 18)),
            static fn (): ScannerInput => new ScannerInput('', '', '~~~~~'),
        ] as $build) {
            try {
                $build();
            } catch (InvalidOption $invalidOption) {
                $messages[] = $invalidOption->getMessage();
            }
        }

        try {
            new ScannerInput()->read(str_repeat('1', 513));
        } catch (InvalidBarcode $invalidBarcode) {
            $messages[] = $invalidBarcode->getMessage();
        }

        self::assertSame([
            'The scanner prefix must be at most 16 bytes; got 17 bytes.',
            'The scanner suffix must be at most 16 bytes; got 18 bytes.',
            'The stand-in for the group separator must be 1 to 4 characters that are neither digits nor letters; got 5 bytes.',
            'The scanned text must be at most 512 bytes; got "513 bytes".',
        ], $messages);
    }

    public function testAnAimIdentifierIsOnlyTheStartOfTheText(): void
    {
        $scan = new ScannerInput()->read('AB]C0123');

        self::assertSame(Symbology::Code128, $scan->symbology);
        self::assertNull($scan->identifier);
        self::assertSame('AB]C0123', $scan->code);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notAscii(): iterable
    {
        yield 'first' => ["\u{e9}A"];
        yield 'last' => ["A\u{e9}"];
    }

    #[DataProvider('notAscii')]
    public function testEveryCharacterIsAscii(string $raw): void
    {
        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('The scanned code must be one or more characters of ASCII');
        new ScannerInput()->read($raw);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function gs1In2d(): iterable
    {
        yield 'GS1 Data Matrix' => [']d2'];
        yield 'GS1 QR code' => [']Q3'];
        yield 'GS1 DataBar' => [']e0'];
        yield 'GS1 DotCode' => [']J1'];
    }

    #[DataProvider('gs1In2d')]
    public function testTheCodesOfGs1CarryElements(string $identifier): void
    {
        $scan = new ScannerInput()->read($identifier.'010950600013435210A1');

        self::assertNull($scan->symbology);
        self::assertSame('A1', $scan->elements?->get('10'));
    }

    public function testADigitalLinkIsReadWhateverTheCaseOfItsScheme(): void
    {
        $scan = new ScannerInput()->read('HTTPS://id.gs1.org/01/09506000134352');

        self::assertNull($scan->symbology);
        self::assertSame('09506000134352', $scan->gtin?->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function almostIsbn10(): iterable
    {
        yield 'a letter first' => ['A0306406152'];
        yield 'a digit more' => ['03064061521'];
        yield 'a line feed after' => ["0306406152\n"];
    }

    #[DataProvider('almostIsbn10')]
    public function testAnIsbn10IsTheWholeCode(string $raw): void
    {
        $scan = new ScannerInput()->read($raw);

        self::assertSame(Symbology::Code128, $scan->symbology);
        self::assertNull($scan->isbn);
    }

    public function testAnEan13HoldingTheDigitsOfABookElsewhereIsNoIsbn(): void
    {
        $scan = new ScannerInput()->read('4009781234563');

        self::assertSame(Symbology::Ean13, $scan->symbology);
        self::assertNull($scan->isbn);
    }

    public function testDigitsAmongLettersAreNoEan(): void
    {
        self::assertSame(Symbology::Code128, new ScannerInput()->read('A012345678905')->symbology);
        self::assertSame(Symbology::Code128, new ScannerInput()->read('A0123456')->symbology);
    }
}
