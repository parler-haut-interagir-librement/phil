<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit;

use Phil\Credits\Attribution;
use Phil\Credits\Contributor;
use Phil\Credits\Internal\Text;
use Phil\Credits\License;
use Phil\Credits\Rights;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
#[CoversClass(Contributor::class)]
#[CoversClass(License::class)]
#[CoversClass(Attribution::class)]
final class TextRulesTest extends TestCase
{
    use AssertsInvalidCredits;

    public function testALineIsTrimmed(): void
    {
        self::assertSame('Ann', Contributor::person(" \u{00A0}Ann\u{3000} ")->name);
    }

    #[DataProvider('refused')]
    public function testALineRefusesControlsAndInvalidText(string $text): void
    {
        self::assertInvalid('the name is not a line of UTF-8 without control characters', static fn (): Contributor => Contributor::person($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'a new line' => ["Ann\nWriter"];
        yield 'a final new line' => ["Ann\n"];
        yield 'a null byte' => ["Ann\0"];
        yield 'U+2028' => ["Ann\u{2028}"];
        yield 'U+2029' => ["Ann\u{2029}"];
        yield 'U+202A' => ["\u{202A}Ann"];
        yield 'U+202E' => ["\u{202E}Ann"];
        yield 'U+2066' => ["Ann\u{2066}"];
        yield 'U+2069' => ["Ann\u{2069}"];
        yield 'invalid UTF-8' => ["Ann\xFF"];
    }

    #[DataProvider('invisible')]
    public function testALineShowsSomething(string $text): void
    {
        self::assertInvalid('the name is empty', static fn (): Contributor => Contributor::person($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invisible(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ["  \u{00A0}"];
        yield 'zero width spaces' => ["\u{200B}\u{200B}"];
        yield 'zero width joiner between spaces' => [" \u{200D} \u{200D} "];
        yield 'byte order mark' => ["\u{FEFF}"];
    }

    public function testAJoinerInsideANameIsKept(): void
    {
        self::assertSame("نیم\u{200C}فاصله", Contributor::person("نیم\u{200C}فاصله")->name);
    }

    public function testTheLengthIsCountedInCharacters(): void
    {
        self::assertSame(200, mb_strlen(Contributor::person(' '.str_repeat('é', 200))->name));
        self::assertInvalid('the name is longer than 200 characters', static fn (): Contributor => Contributor::person(str_repeat('é', 201)));
        self::assertInvalid('the sort name is longer than 200 characters', static fn (): Contributor => Contributor::person('Ann', str_repeat('e', 201)));
        self::assertInvalid('the licence name is longer than 200 characters', static fn (): License => License::of(str_repeat('e', 201)));
        self::assertInvalid('the rights holder is longer than 300 characters', static fn (): Rights => Rights::reserved(str_repeat('e', 301)));
        self::assertInvalid('the credit line is longer than 500 characters', static fn (): Attribution => Attribution::of('a', str_repeat('e', 501)));
        self::assertInvalid('the title of the work used is longer than 300 characters', static fn (): Attribution => Attribution::of('a', 'b', title: str_repeat('e', 301)));
        self::assertSame(500, mb_strlen(Attribution::of('a', str_repeat('e', 500), title: str_repeat('e', 300))->mention));
        self::assertSame(300, mb_strlen((string) Rights::reserved(str_repeat('e', 300))->holder));
        self::assertSame(200, mb_strlen(License::of(str_repeat('e', 200))->name));
    }

    /**
     * « é » is one character on a keyboard of Linux, two in a file name of macOS.
     */
    public function testAnAccentWrittenInTwoCharactersIsWrittenInOne(): void
    {
        $two = "Le\u{0301}o";

        self::assertSame('Léo', Contributor::person($two)->name);
        self::assertSame('Léo', Contributor::person('x', $two)->sortName);
        self::assertSame('Léo', Rights::reserved($two)->holder);
        self::assertSame('Léo', License::of($two)->name);
        self::assertSame(200, mb_strlen(Contributor::person(str_repeat("e\u{0301}", 200))->name));
        self::assertSame('Léo', Text::clean($two, 3));
    }

    public function testCleaningMakesALineOfAnyText(): void
    {
        self::assertSame('Ann Writer', Text::clean("  Ann \n\t\u{202E}Writer\u{2028}", 200));
        self::assertSame('Ann?', Text::clean("Ann\xFF", 200));
        self::assertSame('Ann', Text::clean('Ann Writer', 4));
        self::assertSame('Ann W', Text::clean('Ann Writer', 5));
        self::assertSame('Ann', Text::clean("\nAnn Writer", 3));
        self::assertSame('', Text::clean("\n", 200));
        self::assertSame('', Text::clean("\u{200B}", 200));
        self::assertSame('Zoé', Text::clean('Zoé', 200));
    }

    #[DataProvider('ids')]
    public function testAnIdFitsInAnAnchor(string $id, bool $valid): void
    {
        if ($valid) {
            self::assertSame($id, Attribution::of($id, 'x')->id);

            return;
        }

        self::assertInvalid('the attribution id is not an id of letters, digits, dots, dashes and underscores, 64 at most', static fn (): Attribution => Attribution::of($id, 'x'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function ids(): iterable
    {
        yield 'every kind of character' => ['Az0._-9', true];
        yield 'one character' => ['5', true];
        yield 'sixty-four' => [str_repeat('a', 64), true];
        yield 'sixty-five' => [str_repeat('a', 65), false];
        yield 'empty' => ['', false];
        yield 'a space' => ['a b', false];
        yield 'a dash first' => ['-a', false];
        yield 'a new line last' => ["a\n", false];
        yield 'a quote' => ['a"', false];
        yield 'an accent' => ['é', false];
    }

    #[DataProvider('refusedAddresses')]
    public function testAnAddressIsHttpWithoutUser(string $url, string $reason): void
    {
        self::assertInvalid('the address of the contributor '.$reason, static fn (): Contributor => Contributor::person('Ann', url: $url));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedAddresses(): iterable
    {
        $notHttp = 'is not an http or https address of 2048 bytes at most';

        yield 'a script' => ['javascript:alert(1)', $notHttp];
        yield 'a script after a tab' => ["java\tscript:alert(1)", $notHttp];
        yield 'data' => ['data:text/html,x', $notHttp];
        yield 'ftp' => ['ftp://a.example/', $notHttp];
        yield 'relative' => ['/ann', $notHttp];
        yield 'without a scheme' => ['//a.example/', $notHttp];
        yield 'empty' => ['', $notHttp];
        yield 'too long' => ['https://a.example/'.str_repeat('a', 2031), $notHttp];
        yield 'a user' => ['https://ann@a.example/', 'holds a user name or a password'];
        yield 'a password alone' => ['https://:secret@a.example/', 'holds a user name or a password'];
        yield 'longer once encoded' => ['https://a.example/'.str_repeat('é', 1000), 'is longer than 2048 bytes once encoded'];
    }

    public function testAnAddressIsWrittenAsABrowserWould(): void
    {
        self::assertSame('https://xn--caf-dma.example/%C3%A9', Contributor::person('Ann', url: ' HTTPS://Café.example/é')->url);
        self::assertSame('http://a.example/', License::of('A', 'http://a.example')->url);

        $longest = 'https://a.example/'.str_repeat('a', 2030);
        $kept = Contributor::person('Ann', url: $longest)->url;
        self::assertSame($longest, $kept);
        self::assertSame($longest, Contributor::person('Ann', url: $kept)->url);

        $encoded = 'https://a.example/'.str_repeat('é', 338).'aa';
        self::assertSame(2048, \strlen((string) Contributor::person('Ann', url: $encoded)->url));
    }

    public function testEachAddressIsNamedInItsError(): void
    {
        $refused = ' is not an http or https address of 2048 bytes at most';

        self::assertInvalid('the address of the licence'.$refused, static fn (): License => License::of('A', 'x'));
        self::assertInvalid('the address of the work used'.$refused, static fn (): Attribution => Attribution::of('a', 'b', url: 'x'));
    }
}
