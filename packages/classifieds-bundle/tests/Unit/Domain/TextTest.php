<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Domain;

use Phil\ClassifiedsBundle\Domain\Description;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\ClassifiedsBundle\Domain\HttpsAddress;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\ClassifiedsBundle\Domain\PlainText;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PlainText::class)]
#[CoversClass(Description::class)]
#[CoversClass(Photo::class)]
#[CoversClass(HttpsAddress::class)]
#[CoversClass(InvalidAd::class)]
final class TextTest extends TestCase
{
    use AssertsRefusal;

    public function testADescriptionHasTenToFiveThousandCharacters(): void
    {
        self::assertSame(str_repeat('é', 10), Description::of(str_repeat('é', 10))->value);
        self::assertSame(5_000, mb_strlen(Description::of(str_repeat('🎲', 5_000))->value));

        foreach ([str_repeat('é', 9), str_repeat('a', 5_001), '         a         '] as $refused) {
            self::assertProblem(AdProblem::InvalidDescription, static fn (): Description => Description::of($refused));
        }
    }

    #[DataProvider('refusedCharacters')]
    public function testNoControlOrFormatCharacterIsTaken(string $character): void
    {
        self::assertNull(PlainText::line('Board'.$character.'game', 1, 100));
        self::assertNull(PlainText::lines('Board'.$character.'game', 1, 100));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedCharacters(): iterable
    {
        yield 'a null byte' => ["\0"];

        yield 'bytes that are not UTF-8' => ["\xC3\x28"];

        yield 'text read from right to left' => ["\u{202E}"];

        yield 'a space without width' => ["\u{200B}"];

        yield 'an escape' => ["\e"];
    }

    public function testTheJoinerOfAnEmojiIsKept(): void
    {
        self::assertSame('For the 👩‍👧 family', PlainText::line('For the 👩‍👧 family', 1, 100));
        self::assertSame("For\nthe 👩‍👧", PlainText::lines("For\nthe 👩‍👧", 1, 100));
    }

    public function testALineFoldsItsWhiteSpace(): void
    {
        self::assertSame('a b c d e', PlainText::line("  a\t\tb\u{00A0}c\r\nd\u{2028}\u{2029} e\n", 1, 9));
        self::assertNull(PlainText::line(" \n ", 1, 9));
        self::assertSame('', PlainText::line(' ', 0, 9));
        self::assertNull(PlainText::line('abcdefghij', 1, 9));
    }

    public function testLinesKeepTheirBreaks(): void
    {
        self::assertSame("one\ntwo\nthree\nfour\n\nfive  six", PlainText::lines("\n one\r\ntwo\rthree\u{2028}four  \n\t\n\n\u{00A0}\nfive\t\u{00A0}six \n", 1, 100));
        self::assertSame("a\n\nb", PlainText::lines("a\u{2029}\nb", 1, 100));
    }

    public function testTheSizeIsCheckedInBytesBeforeAnyPatternRuns(): void
    {
        self::assertSame('🎲', PlainText::line('🎲', 1, 1));
        self::assertNull(PlainText::line('    a', 1, 1));
        self::assertSame('a', PlainText::line('   a', 1, 1));
        self::assertNull(PlainText::lines('    a', 1, 1));
        self::assertSame('a', PlainText::lines('   a', 1, 1));
    }

    /**
     * macOS gives `é` as two characters where a keyboard gives one.
     */
    public function testAnAccentTypedAsTwoCharactersIsKeptAsOne(): void
    {
        self::assertSame("Montr\u{E9}al", PlainText::line("Montre\u{301}al", 1, 8));
        self::assertSame("Montr\u{E9}al", PlainText::lines("Montre\u{301}al", 1, 8));
        self::assertSame(PlainText::key("MONTR\u{C9}AL"), PlainText::key("montre\u{301}al"));
        self::assertSame("montr\u{E9}al", PlainText::key("MONTRE\u{301}AL"));
        // Folding a letter whose capital has no single character gives two: they are composed again.
        self::assertSame(PlainText::key("\u{390}"), PlainText::key("\u{3B9}\u{308}\u{301}"));
        self::assertSame("\u{390}", PlainText::key("\u{390}"));
    }

    public function testTheTextOfAPhotoHasOneToTwoHundredAndFiftyCharacters(): void
    {
        self::assertSame(['p1', str_repeat('é', 250)], [Photo::of('p1', str_repeat('é', 250))->id, Photo::of('p1', str_repeat('é', 250))->alt]);
        self::assertSame(['p1', 'The box'], [Photo::of('p1', 'x')->describedAs(' The  box ')->id, Photo::of('p1', 'x')->describedAs(' The  box ')->alt]);

        foreach (['', '  ', str_repeat('a', 251)] as $refused) {
            self::assertProblem(AdProblem::InvalidAltText, static fn (): Photo => Photo::of('p1', $refused));
            self::assertProblem(AdProblem::InvalidAltText, static fn (): Photo => Photo::of('p1', 'x')->describedAs($refused));
        }
    }

    public function testAnAddressOfTheConfigurationIsInHttps(): void
    {
        self::assertSame('https://example.org/list', HttpsAddress::of('https://example.org/list'));

        foreach (['http://example.org/', 'javascript:alert(1)', '//example.org/', 'example.org', '', 'https://', 'https://user:secret@example.org/'] as $refused) {
            self::assertNull(HttpsAddress::of($refused), $refused);
        }
    }

    public function testTheTextOfAPhotoIsCheckedBeforeItsFile(): void
    {
        self::assertSame('The box', Photo::alt('  The   box '));
    }

    public function testARefusalSaysWhy(): void
    {
        $previous = new RuntimeException('Too heavy.');
        $invalid = InvalidAd::because(AdProblem::InvalidPhoto, 'The library refuses it.', $previous);

        self::assertSame(['The library refuses it.', $previous], [$invalid->getMessage(), $invalid->getPrevious()]);
    }
}
