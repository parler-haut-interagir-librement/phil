<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Unit;

use Phil\AnnouncementBar\Exception\InvalidAnnouncement;
use Phil\AnnouncementBar\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
#[CoversClass(InvalidAnnouncement::class)]
final class TextTest extends TestCase
{
    public function testALineIsTrimmedOfSpacesAndNoBreakSpaces(): void
    {
        self::assertSame('Doors open at 9', Text::line(" \u{00A0}Doors open at 9 \u{00A0}", 20, 'message'));
    }

    public function testALineCountsCharactersNotBytes(): void
    {
        self::assertSame('Été', Text::line('Été', 3, 'message'));
        self::assertSame('voilà', Text::line(" voilà\u{00A0}", 5, 'message'));
        self::assertSame('à  à', Text::line("\u{00A0}à  à ", 4, 'message'));
        self::assertSame('👩‍👩‍👧 family day', Text::line('👩‍👩‍👧 family day', 16, 'message'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRefusedLines(): iterable
    {
        yield 'empty' => ['', 'The message is UTF-8 text of 1 to 5 characters.'];
        yield 'only spaces' => ["  \u{00A0} ", 'The message is UTF-8 text of 1 to 5 characters.'];
        yield 'too long' => ['abcdef', 'The message is UTF-8 text of 1 to 5 characters.'];
        yield 'not UTF-8' => ["ab\xC3", 'The message is UTF-8 text of 1 to 5 characters.'];
        yield 'line break' => ["a\nb", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'NUL' => ["a\0b", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'DEL' => ["a\x7Fb", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'line separator' => ["a\u{2028}b", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'paragraph separator' => ["a\u{2029}b", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'right-to-left override' => ["a\u{202E}b", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'left-to-right embedding' => ["a\u{202A}b", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'first strong isolate' => ["a\u{2068}b", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'left-to-right isolate' => ["a\u{2066}b", 'The message is on one line, without control or bidirectional override characters.'];
        yield 'pop directional isolate' => ["a\u{2069}b", 'The message is on one line, without control or bidirectional override characters.'];
    }

    #[DataProvider('provideRefusedLines')]
    public function testRefusedLines(string $text, string $message): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because($message));

        Text::line($text, 5, 'message');
    }

    public function testATabIsAControlCharacter(): void
    {
        $this->expectException(InvalidAnnouncement::class);

        Text::line("a\tb", 5, 'message');
    }

    public function testRightToLeftTextIsKept(): void
    {
        self::assertSame('مرحبا', Text::line('مرحبا', 5, 'message'));
    }

    public function testATokenIsVisibleAscii(): void
    {
        self::assertSame('ROLE_ADMIN', Text::token('ROLE_ADMIN', 10, 'role'));
        self::assertSame('!~', Text::token('!~', 2, 'role'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusedTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => ['ROLE_ADMINS'];
        yield 'space' => ['ROLE ADMIN'];
        yield 'non-ASCII' => ['rôle'];
        yield 'control' => ["ROLE\x7F"];
        yield 'a line after' => ["ROLE\nX"];
        yield 'a trailing line break' => ["ROLE\n"];
    }

    #[DataProvider('provideRefusedTokens')]
    public function testRefusedTokens(string $token): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because('The role is 1 to 10 visible ASCII characters, without spaces.'));

        Text::token($token, 10, 'role');
    }
}
