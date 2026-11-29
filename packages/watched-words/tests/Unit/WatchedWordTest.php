<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use Closure;
use Phil\WatchedWords\Action;
use Phil\WatchedWords\Exception\InvalidInput;
use Phil\WatchedWords\Internal\Folder;
use Phil\WatchedWords\PatternKind;
use Phil\WatchedWords\WatchedWord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WatchedWord::class)]
#[CoversClass(InvalidInput::class)]
#[UsesClass(Action::class)]
#[UsesClass(Folder::class)]
final class WatchedWordTest extends TestCase
{
    public function testHoldsWhatItWasGiven(): void
    {
        $entry = new WatchedWord('slur-12', '  bad word  ', Action::Block);

        self::assertSame('slur-12', $entry->id);
        self::assertSame('bad word', $entry->pattern);
        self::assertSame(Action::Block, $entry->action);
        self::assertNull($entry->argument);
        self::assertSame(PatternKind::Words, $entry->kind);
        self::assertFalse($entry->caseSensitive);
        self::assertNull($entry->regex());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validIdentifiers(): iterable
    {
        yield 'digits' => ['42'];
        yield 'one character' => ['a'];
        yield 'uuid' => ['0190f3c4-7a1b-7cde-8f00-123456789abc'];
        yield 'separators' => ['a_b.c:d-e'];
        yield 'longest' => [str_repeat('x', 128)];
    }

    #[DataProvider('validIdentifiers')]
    public function testAcceptsIdentifiers(string $id): void
    {
        self::assertSame($id, new WatchedWord($id, 'word', Action::Flag)->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('x', 129)];
        yield 'leading dash' => ['-a'];
        yield 'leading underscore' => ['_a'];
        yield 'space' => ['a b'];
        yield 'accent' => ['é'];
        yield 'trailing newline' => ["a\n"];
        yield 'byte order mark' => ["a\u{FEFF}b"];
        yield 'slash' => ['a/b'];
    }

    #[DataProvider('invalidIdentifiers')]
    public function testRefusesIdentifiers(string $id): void
    {
        try {
            new WatchedWord($id, 'word', Action::Flag);
            self::fail('The identifier was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertSame('An entry identifier holds 1 to 128 ASCII letters, digits, `_`, `.`, `:` or `-`, and starts with a letter or a digit.', $invalidInput->getMessage());
            self::assertNull($invalidInput->entry);
        }
    }

    public function testAWordsPatternHoldsUpTo200Characters(): void
    {
        $longest = str_repeat('é', 200);
        self::assertSame($longest, new WatchedWord('a', $longest, Action::Flag)->pattern);

        $this->assertRefused('A words pattern holds 1 to 200 characters.', 'a', static fn (): WatchedWord => new WatchedWord('a', $longest.'é', Action::Flag));
    }

    public function testAWordsPatternIsNotBlank(): void
    {
        $this->assertRefused('A words pattern holds 1 to 200 characters.', 'a', static fn (): WatchedWord => new WatchedWord('a', '   ', Action::Flag));
    }

    public function testAWordsPatternHoldsUpToEightWords(): void
    {
        self::assertSame('a b c d e f g h', new WatchedWord('a', 'a b c d e f g h', Action::Flag)->pattern);

        $this->assertRefused('A words pattern holds at most 8 words.', 'a', static fn (): WatchedWord => new WatchedWord('a', 'a b c d e f g h i', Action::Flag));
    }

    public function testAWordHoldsUpToFourStars(): void
    {
        self::assertSame('*a*b*c**', new WatchedWord('a', '*a*b*c**', Action::Flag)->pattern);

        $this->assertRefused('A word of a pattern holds at most 4 stars.', 'a', static fn (): WatchedWord => new WatchedWord('a', '*a*b*c*d*', Action::Flag));
    }

    public function testALoneStarStandsForAWordOfAPhrase(): void
    {
        self::assertSame('bad * day', new WatchedWord('a', 'bad * day', Action::Flag)->pattern);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function patternsWithoutLetters(): iterable
    {
        yield 'a star' => ['*'];
        yield 'stars' => ['** *'];
        yield 'punctuation' => ['!!! ...'];
    }

    #[DataProvider('patternsWithoutLetters')]
    public function testAWordsPatternHoldsALetter(string $pattern): void
    {
        $this->assertRefused('A words pattern holds at least one letter or digit besides its stars.', 'a', static fn (): WatchedWord => new WatchedWord('a', $pattern, Action::Flag));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableText(): iterable
    {
        yield 'invalid UTF-8' => ["bad\xff"];
        yield 'control character' => ["bad\tword"];
        yield 'format character' => ["bad\u{200B}word"];
    }

    #[DataProvider('unreadableText')]
    public function testAWordsPatternIsPlainText(string $pattern): void
    {
        $this->assertRefused('A pattern is UTF-8 text without control or format characters.', 'a', static fn (): WatchedWord => new WatchedWord('a', $pattern, Action::Flag));
    }

    public function testARegexIsDelimitedAndCaseInsensitiveUnlessAsked(): void
    {
        $entry = new WatchedWord('a', ' \d+ ', Action::Hold, null, PatternKind::Regex);

        self::assertSame(' \d+ ', $entry->pattern);
        self::assertSame("\x01 \\d+ \x01iu", $entry->regex());
        self::assertSame("\x01\\d+\x01u", new WatchedWord('a', '\d+', Action::Hold, null, PatternKind::Regex, true)->regex());
    }

    public function testARegexHoldsUpTo500Bytes(): void
    {
        $longest = str_repeat('a', 500);
        self::assertSame($longest, new WatchedWord('a', $longest, Action::Hold, null, PatternKind::Regex)->pattern);

        $this->assertRefused('A regex pattern holds 1 to 500 bytes.', 'a', static fn (): WatchedWord => new WatchedWord('a', $longest.'a', Action::Hold, null, PatternKind::Regex));
    }

    public function testARegexIsNotEmpty(): void
    {
        $this->assertRefused('A regex pattern holds 1 to 500 bytes.', 'a', static fn (): WatchedWord => new WatchedWord('a', '', Action::Hold, null, PatternKind::Regex));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeRegexes(): iterable
    {
        yield 'invalid UTF-8' => ["a\xff"];
        yield 'delimiter' => ["a\x01i"];
        yield 'nul' => ["a\0"];
    }

    #[DataProvider('unsafeRegexes')]
    public function testARegexIsTextWithoutItsDelimiter(string $pattern): void
    {
        $this->assertRefused('A regex pattern is UTF-8 text without the bytes 0 and 1.', 'a', static fn (): WatchedWord => new WatchedWord('a', $pattern, Action::Hold, null, PatternKind::Regex));
    }

    public function testARegexCompiles(): void
    {
        $this->assertRefused('The regex pattern does not compile: Internal error.', 'a', static fn (): WatchedWord => new WatchedWord('a', 'a(b', Action::Hold, null, PatternKind::Regex));
    }

    public function testARegexMatchingAnEmptyTextIsRefused(): void
    {
        $this->assertRefused('A regex pattern that matches an empty text would match every text.', 'a', static fn (): WatchedWord => new WatchedWord('a', 'x*', Action::Hold, null, PatternKind::Regex));
    }

    public function testCompilingARegexLeavesNoErrorHandler(): void
    {
        $previous = set_error_handler(static fn (): bool => false);
        restore_error_handler();

        try {
            new WatchedWord('a', 'a(b', Action::Hold, null, PatternKind::Regex);
        } catch (InvalidInput) {
        }

        $current = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        self::assertSame($previous, $current);
    }

    public function testCompilingARegexStaysSilent(): void
    {
        $display = ini_set('display_errors', '1');
        $level = error_reporting(\E_ALL);
        $this->expectOutputString('');

        try {
            new WatchedWord('a', 'a(b', Action::Hold, null, PatternKind::Regex);
            self::fail('The regex was accepted.');
        } catch (InvalidInput) {
        } finally {
            error_reporting($level);
            ini_set('display_errors', false === $display ? '' : $display);
        }
    }

    public function testAnActionWithoutArgumentRefusesOne(): void
    {
        $this->assertRefused('The action "censor" takes no argument.', 'a', static fn (): WatchedWord => new WatchedWord('a', 'word', Action::Censor, ''));
    }

    public function testAnActionWithArgumentNeedsOne(): void
    {
        $this->assertRefused('The action "tag" needs an argument.', 'a', static fn (): WatchedWord => new WatchedWord('a', 'word', Action::Tag));
    }

    public function testAReplacementIsTrimmedAndMayBeEmpty(): void
    {
        self::assertSame('oh well', new WatchedWord('a', 'word', Action::Replace, ' oh well ')->argument);
        self::assertSame('', new WatchedWord('a', 'word', Action::Replace, '')->argument);
    }

    public function testAReplacementHoldsUpTo200Characters(): void
    {
        $longest = str_repeat('é', 200);
        self::assertSame($longest, new WatchedWord('a', 'word', Action::Replace, $longest)->argument);

        $this->assertRefused('A replacement holds at most 200 characters.', 'a', static fn (): WatchedWord => new WatchedWord('a', 'word', Action::Replace, $longest.'é'));
    }

    public function testAReplacementIsPlainText(): void
    {
        $this->assertRefused('A replacement is UTF-8 text without control or format characters.', 'a', static fn (): WatchedWord => new WatchedWord('a', 'word', Action::Replace, "a\x00"));
    }

    public function testALinkIsNormalised(): void
    {
        self::assertSame('https://example.com/faq', new WatchedWord('a', 'faq', Action::Link, 'HTTPS://Example.COM:443/a/../faq')->argument);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLinks(): iterable
    {
        yield 'script' => ['javascript:alert(1)'];
        yield 'relative' => ['/faq'];
        yield 'data' => ['data:text/html,x'];
    }

    #[DataProvider('invalidLinks')]
    public function testALinkIsAnAbsoluteWebAddress(string $link): void
    {
        try {
            new WatchedWord('a', 'faq', Action::Link, $link);
            self::fail('The link was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertStringStartsWith('A link is an absolute http or https address: ', $invalidInput->getMessage());
            self::assertGreaterThan(\strlen('A link is an absolute http or https address: '), \strlen($invalidInput->getMessage()));
            self::assertSame('a', $invalidInput->entry);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validTags(): iterable
    {
        yield 'word' => ['spoilers', 'spoilers'];
        yield 'one letter' => ['x', 'x'];
        yield 'separators' => [' content warning_2-b ', 'content warning_2-b'];
        yield 'accents' => ['épée', 'épée'];
        yield 'longest' => [str_repeat('t', 64), str_repeat('t', 64)];
        yield 'longest in accents' => [str_repeat('é', 64), str_repeat('é', 64)];
        yield 'wide letters' => ['Āă', 'Āă'];
    }

    #[DataProvider('validTags')]
    public function testAcceptsTags(string $tag, string $stored): void
    {
        self::assertSame($stored, new WatchedWord('a', 'word', Action::Tag, $tag)->argument);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTags(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('t', 65)];
        yield 'leading dash' => ['-a'];
        yield 'trailing dash' => ['a-'];
        yield 'markup' => ['<b>'];
        yield 'trailing newline' => ["a\n"];
    }

    #[DataProvider('invalidTags')]
    public function testRefusesTags(string $tag): void
    {
        $this->expectException(InvalidInput::class);
        new WatchedWord('a', 'word', Action::Tag, $tag);
    }

    public function testRefusesATagOfMoreThan64Characters(): void
    {
        $this->assertRefused('A tag holds 1 to 64 letters, digits, spaces, `_` or `-`, and starts and ends with a letter or a digit.', 'a', static fn (): WatchedWord => new WatchedWord('a', 'word', Action::Tag, str_repeat('t', 65)));
    }

    /**
     * @param Closure(): mixed $build
     */
    private function assertRefused(string $message, ?string $entry, Closure $build): void
    {
        try {
            $build();
            self::fail('The value was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertSame($message, $invalidInput->getMessage());
            self::assertSame($entry, $invalidInput->entry);
        }
    }
}
