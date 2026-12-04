<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Isbn;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Isbn::class)]
final class IsbnTest extends TestCase
{
    public function testAnIsbn10BecomesAnEan13AndKeepsWhatWasEntered(): void
    {
        $isbn = Isbn::fromString(' 0-306-40615-2 ');

        self::assertSame('0-306-40615-2', $isbn->entered);
        self::assertSame('9780306406157', $isbn->isbn13);
        self::assertSame('0306406152', $isbn->isbn10);
        self::assertTrue($isbn->checkDigitChanged());
        self::assertSame('09780306406157', $isbn->toGtin()->value);
        self::assertSame('9780306406157', $isbn->toGtin()->scanned);
    }

    public function testAnIsbn10EndingWithXIsReadInEitherCase(): void
    {
        $isbn = Isbn::fromString('080442957x');

        self::assertSame('9780804429573', $isbn->isbn13);
        self::assertSame('080442957X', $isbn->isbn10);
        self::assertTrue($isbn->checkDigitChanged());
    }

    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function written(): iterable
    {
        yield 'with its label' => ['ISBN 978-0-306-40615-7', '9780306406157', '0306406152'];
        yield 'with its label and a colon' => ['ISBN: 9780306406157', '9780306406157', '0306406152'];
        yield 'labelled ISBN-13' => ['isbn-13: 978 0 306 40615 7', '9780306406157', '0306406152'];
        yield 'labelled ISBN-10' => ['ISBN-10 0306406152', '9780306406157', '0306406152'];
        yield 'a 979 has no ISBN-10' => ['979-10-90636-07-1', '9791090636071', null];
    }

    #[DataProvider('written')]
    public function testHyphensSpacesAndTheLabelAreDropped(string $text, string $isbn13, ?string $isbn10): void
    {
        $isbn = Isbn::fromString($text);

        self::assertSame($isbn13, $isbn->isbn13);
        self::assertSame($isbn10, $isbn->isbn10);
    }

    public function testAnIsbn13KeepsItsCheckDigit(): void
    {
        self::assertFalse(Isbn::fromString('978-0-306-40615-7')->checkDigitChanged());
    }

    public function testAnIsbn10WhoseCheckDigitTheEan13KeepsHasNotChanged(): void
    {
        $isbn = Isbn::fromString('3-06406-156-9');

        self::assertSame('9783064061569', $isbn->isbn13);
        self::assertFalse($isbn->checkDigitChanged());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notIsbns(): iterable
    {
        yield 'nine digits' => ['030640615'];
        yield 'an X inside' => ['03064X6152'];
        yield 'a wrong ISBN-10 check' => ['0306406153'];
        yield 'a wrong ISBN-13 check' => ['9780306406158'];
        yield 'an EAN-13 that is no book' => ['4006381333931'];
        yield 'a line feed' => ["0306406152\nx"];
        yield 'empty' => [''];
    }

    #[DataProvider('notIsbns')]
    public function testANonIsbnIsRefused(string $text): void
    {
        $this->expectException(InvalidBarcode::class);
        Isbn::fromString($text);
    }

    public function testTheMessagesSayTheCheckExpected(): void
    {
        try {
            Isbn::fromString('0306406153');
            self::fail('The ISBN-10 was accepted.');
        } catch (InvalidBarcode $invalidBarcode) {
            self::assertStringContainsString('ISBN-10 "0306406153" is wrong: 2 was expected', $invalidBarcode->getMessage());
        }

        $this->expectExceptionMessageIsOrContains('ISBN-13 "9780306406158" is wrong: 7 was expected');
        Isbn::fromString('9780306406158');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notIsbn13(): iterable
    {
        yield 'thirteen digits after a letter' => ['A9780306406157'];
        yield 'fourteen digits' => ['97803064061571'];
    }

    #[DataProvider('notIsbn13')]
    public function testAnIsbn13IsTheWholeText(string $text): void
    {
        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('The ISBN must be ten characters, the last a digit or X, or thirteen digits starting with 978 or 979; got ');
        Isbn::fromString($text);
    }

    public function testAnIsbn10EndingWithASmallXHasChangedItsCheckDigit(): void
    {
        self::assertTrue(Isbn::fromString('080442957x')->checkDigitChanged());
    }
}
