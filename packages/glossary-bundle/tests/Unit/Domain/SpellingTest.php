<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Domain;

use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;
use Phil\GlossaryBundle\Domain\ValueObject\Spelling;
use Phil\GlossaryBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Spelling::class)]
final class SpellingTest extends TestCase
{
    use AssertsThrown;

    public function testWhiteSpaceIsTrimmedAndCollapsed(): void
    {
        self::assertSame('ISBN 13', Spelling::of("  ISBN \t\u{00A0} 13\n")->text);
        self::assertSame('a b', Spelling::of("a\u{202F}b")->text);
    }

    public function testASpellingIsComposed(): void
    {
        self::assertSame("\u{00E9}l\u{00E8}ve", Spelling::of("e\u{0301}le\u{0300}ve")->text);
    }

    public function testTheKeyFoldsTheCaseOnlyWhenTheCaseDoesNotCount(): void
    {
        $spelling = Spelling::of('BAnQ');

        self::assertSame('BAnQ', $spelling->key(true));
        self::assertSame('banq', $spelling->key(false));
        self::assertSame('élève', Spelling::of('ÉLÈVE')->key(false));
    }

    public function testTheLongestSpellingIsAHundredAndTwentyCharacters(): void
    {
        self::assertSame(120, mb_strlen(Spelling::of(str_repeat('é', 120))->text));

        self::assertThrown(InvalidTerm::class, '1 to 120 characters', static fn (): mixed => Spelling::of(str_repeat('é', 121)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => ['', '1 to 120 characters'];
        yield 'blank' => [" \u{00A0} ", '1 to 120 characters'];
        yield 'invalid UTF-8' => ["IS\xFFBN", 'valid UTF-8'];
        yield 'control character' => ["IS\x07BN", 'no control'];
        yield 'zero-width space' => ["IS\u{200B}BN", 'no control'];
    }

    #[DataProvider('refused')]
    public function testARefusedSpelling(string $text, string $message): void
    {
        self::assertThrown(InvalidTerm::class, $message, static fn (): mixed => Spelling::of($text));
    }

    /**
     * Fifty distinct letters outside ASCII, to see where a message is cut.
     */
    private static function letters(): string
    {
        return implode('', array_map(static fn (int $i): string => mb_chr(0x100 + $i), range(0, 49)));
    }

    public function testTheMessageQuotesTheFirstFortyCharacters(): void
    {
        $first = implode('', array_map(static fn (int $i): string => mb_chr(0x100 + $i), range(0, 39)));

        self::assertThrown(InvalidTerm::class, 'A spelling holds 1 to 120 characters; "'.$first.'" does not.', static fn (): mixed => Spelling::of(self::letters().str_repeat('a', 80)));
        self::assertThrown(InvalidTerm::class, 'no control nor invisible formatting character; "'.$first.'" does.', static fn (): mixed => Spelling::of(self::letters()."\x07"));
    }
}
