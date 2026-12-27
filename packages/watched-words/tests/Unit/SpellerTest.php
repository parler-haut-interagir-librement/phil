<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use Phil\WatchedWords\Evasion;
use Phil\WatchedWords\Internal\Folder;
use Phil\WatchedWords\Internal\Speller;
use Phil\WatchedWords\Internal\TextWord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Speller::class)]
#[UsesClass(Evasion::class)]
#[UsesClass(Folder::class)]
#[UsesClass(TextWord::class)]
final class SpellerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<array{string, string}>}>
     */
    public static function texts(): iterable
    {
        yield 'nothing' => ['', []];
        yield 'words' => ['just a word', []];
        yield 'one run' => ['É.t.é', [['ete', 'É.t.é']]];
        yield 'two runs' => ['b a d, d o g', [['bad', 'b a d'], ['dog', 'd o g']]];
        yield 'one-letter words at both ends' => ['a b c d y', [['abcdy', 'a b c d y'], ['abcd', 'a b c d'], ['bcdy', 'b c d y'], ['bcd', 'b c d']]];
        yield 'two stretches' => ['b a d  d o g', [
            ['badog', 'b a d  d o g'],
            ['bad', 'b a d'],
            ['dog', 'd o g'],
        ]];
        yield 'a letter between two separators' => ['b e d.o.g', [
            ['bedog', 'b e d.o.g'],
            ['bed', 'b e d'],
            ['dog', 'd.o.g'],
        ]];
        yield 'the separator changes three times' => ['b c d.f.g h j', [
            ['bcdfghj', 'b c d.f.g h j'],
            ['bcd', 'b c d'],
            ['dfg', 'd.f.g'],
            ['ghj', 'g h j'],
        ]];
        yield 'the separator changes at once' => ['x.b a d', [['xbad', 'x.b a d'], ['bad', 'b a d']]];
        yield 'signs side by side' => ['x $$ b', []];
        yield 'fullwidth numbers' => ['４ ５ ５', []];
        yield 'a word after numbers' => ['1 2 3, b a d', [['bad', 'b a d']]];
        yield 'numbers' => ['1 2 3', []];
        yield 'a letter among numbers' => ['4 5 s', [['as', '4 5 s']]];
    }

    /**
     * @param list<array{string, string}> $expected the letters of each word, and the part of the text it covers
     */
    #[DataProvider('texts')]
    public function testReadsSpelledWords(string $text, array $expected): void
    {
        $words = new Speller(new Folder(new Evasion()))->words($text);

        self::assertNotNull($words);
        self::assertSame($expected, array_map(static fn (TextWord $word): array => [$word->foldedKey, substr($text, $word->offset, $word->length)], $words));
    }

    public function testKeepsTheLettersAsTyped(): void
    {
        $words = new Speller(new Folder(new Evasion()))->words('N.A.A.S') ?? [];

        self::assertSame(['NAAS'], array_column($words, 'rawKey'));
        self::assertSame([['N', 1], ['A', 1], ['A', 1], ['S', 1]], $words[0]->raw);
    }

    public function testGivesAFewWordsPerLetterAtMost(): void
    {
        $letters = 0;

        foreach (new Speller(new Folder(new Evasion(repeats: false)))->words(str_repeat('a b  ', 5_000)) ?? [] as $word) {
            $letters += \count($word->folded);
        }

        self::assertLessThan(4 * 10_000 + 1, $letters);
    }
}
