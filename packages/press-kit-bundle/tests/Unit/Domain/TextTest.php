<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;
use Phil\PressKitBundle\Domain\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
#[CoversClass(InvalidPressKit::class)]
final class TextTest extends TestCase
{
    public function testATextIsTrimmedAndBoundedInCharacters(): void
    {
        self::assertSame('Été', Text::of('  Été ', 3, 'name'));
        self::assertSame(str_repeat('é', 5), Text::of(str_repeat('é', 5), 5, 'name'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badTexts(): iterable
    {
        yield 'empty' => ['  ', 'The name is empty.'];
        yield 'too long' => [str_repeat('é', 6), 'The name has 5 characters at most.'];
        yield 'two lines' => ["a\nb", 'The name is not UTF-8 text on one line.'];
        yield 'control' => ["a\x07b", 'The name is not UTF-8 text on one line.'];
        yield 'not UTF-8' => ["a\xffb", 'The name is not UTF-8 text on one line.'];
    }

    #[DataProvider('badTexts')]
    public function testABadTextIsRefused(string $text, string $message): void
    {
        $this->expectExceptionObject(InvalidPressKit::because($message));

        Text::of($text, 5, 'name');
    }

    public function testAnOptionalTextMayBeNone(): void
    {
        self::assertNull(Text::optional(null, 5, 'name'));
        self::assertNull(Text::optional('   ', 5, 'name'));
        self::assertSame('a', Text::optional(' a ', 5, 'name'));
    }

    public function testLinesKeepTheirBreaksAsNewLines(): void
    {
        self::assertSame("one\ntwo\n\nthree", Text::lines("\r\n one\r\ntwo\r\rthree \n", 20, 'text'));
        self::assertSame('ab', Text::lines('ab', 2, 'text'));
        self::assertNull(Text::optionalLines(null, 5, 'text'));
        self::assertNull(Text::optionalLines(" \n ", 5, 'text'));
        self::assertSame("a\nb", Text::optionalLines("a\nb", 5, 'text'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badLines(): iterable
    {
        yield 'empty' => ["\n \n", 'The text is empty.'];
        yield 'too long' => ['abc', 'The text has 2 characters at most.'];
        yield 'control' => ["a\tb", 'The text is not UTF-8 text.'];
        yield 'not UTF-8' => ["\xff", 'The text is not UTF-8 text.'];
    }

    #[DataProvider('badLines')]
    public function testBadLinesAreRefused(string $text, string $message): void
    {
        $this->expectExceptionObject(InvalidPressKit::because($message));

        Text::lines($text, 2, 'text');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addresses(): iterable
    {
        yield 'https' => ['https://example.com/a?b=c#d'];
        yield 'path' => ['/store/lantern'];
        yield 'root' => ['/'];
        yield 'longest' => ['https://e.com/'.str_repeat('a', Text::URL_LENGTH - 14)];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsHttpsOrAPath(string $address): void
    {
        self::assertSame($address, Text::address(' '.$address.' ', 'a link'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badAddresses(): iterable
    {
        yield 'empty' => [''];
        yield 'http' => ['http://example.com'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'protocol-relative' => ['//example.com'];
        yield 'backslash' => ['/\\example.com'];
        yield 'no host' => ['https:///a'];
        yield 'space' => ['/a b'];
        yield 'trailing line' => ["/a\n".'x'];
        yield 'too long' => ['https://e.com/'.str_repeat('a', Text::URL_LENGTH - 13)];
        yield 'text before' => ['x https://example.com'];
    }

    #[DataProvider('badAddresses')]
    public function testABadAddressIsRefused(string $address): void
    {
        $this->expectExceptionObject(InvalidPressKit::because('The address of a link is an HTTPS address or a path of the site, without spaces.'));

        Text::address($address, 'a link');
    }

    public function testAKeyIsLowercaseWithInnerHyphens(): void
    {
        self::assertSame('a', Text::key('a', 'key'));
        self::assertSame('lantern-2026', Text::key('lantern-2026', 'key'));
        self::assertSame(str_repeat('a', 64), Text::key(str_repeat('a', 64), 'key'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'capital' => ['Lantern'];
        yield 'leading hyphen' => ['-a'];
        yield 'trailing hyphen' => ['a-'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'new line' => ["a\n"];
        yield 'slash' => ['a/b'];
    }

    #[DataProvider('badKeys')]
    public function testABadKeyIsRefused(string $key): void
    {
        $this->expectExceptionObject(InvalidPressKit::because(\sprintf('The key is lowercase letters, digits and inner hyphens, 64 characters at most; "%s" is not.', $key)));

        Text::key($key, 'key');
    }

    public function testAMediumIsALowercaseUuid(): void
    {
        self::assertSame('0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a6b', Text::medium('0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a6b', 'a logo'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMedia(): iterable
    {
        yield 'capitals' => ['0193A5B2-7C1D-7E8F-9A0B-1C2D3E4F5A6B'];
        yield 'short' => ['0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a6'];
        yield 'new line' => ["0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a6b\n"];
        yield 'before' => ['x0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a6b'];
    }

    #[DataProvider('badMedia')]
    public function testABadMediumIsRefused(string $medium): void
    {
        $this->expectExceptionObject(InvalidPressKit::because(\sprintf('The medium of a logo is a lowercase UUID; "%s" is not.', $medium)));

        Text::medium($medium, 'a logo');
    }

    public function testAnEmailAddressIsOptional(): void
    {
        self::assertNull(Text::email(null));
        self::assertNull(Text::email('  '));
        self::assertSame('press@example.com', Text::email(' press@example.com '));
        self::assertSame('presse@exemple.québec', Text::email('presse@exemple.québec'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badEmails(): iterable
    {
        yield 'no at' => ['press.example.com'];
        yield 'no dot' => ['press@example'];
        yield 'trailing dot' => ['press@example.'];
        yield 'two at' => ['a@b@example.com'];
        yield 'angle' => ['<a>@example.com'];
        yield 'long local part' => [str_repeat('a', 65).'@example.com'];
        yield 'before' => ['x y@example.com'];
    }

    #[DataProvider('badEmails')]
    public function testABadEmailAddressIsRefused(string $email): void
    {
        $this->expectExceptionObject(InvalidPressKit::because(\sprintf('"%s" is not an email address.', $email)));

        Text::email($email);
    }

    public function testALongEmailAddressIsRefused(): void
    {
        $this->expectExceptionObject(InvalidPressKit::because('The email address of the press contact has 254 characters at most.'));

        Text::email(str_repeat('a', 60).'@'.str_repeat('b', 190).'.com');
    }

    public function testNamesCompareWithoutCaseAndAroundSpaces(): void
    {
        self::assertTrue(Text::sameName(' ÉLISE Roy', 'élise roy '));
        self::assertFalse(Text::sameName('Élise Roy', 'Elise Roy'));
        self::assertTrue(Text::sameName('élise', 'ÉLISE'));
    }
}
