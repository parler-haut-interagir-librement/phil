<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit\Similarity;

use Phil\DuplicateDetector\Similarity\Exact;
use Phil\DuplicateDetector\Similarity\JaroWinkler;
use Phil\DuplicateDetector\Similarity\Levenshtein;
use Phil\DuplicateDetector\Similarity\SimilarityInterface;
use Phil\DuplicateDetector\Similarity\TokenSet;
use Phil\DuplicateDetector\Similarity\Trigram;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Exact::class)]
#[CoversClass(Levenshtein::class)]
#[CoversClass(JaroWinkler::class)]
#[CoversClass(Trigram::class)]
#[CoversClass(TokenSet::class)]
final class SimilaritiesTest extends TestCase
{
    /**
     * @return iterable<string, array{SimilarityInterface, string, string, float}>
     */
    public static function known(): iterable
    {
        yield 'exact, same' => [new Exact(), 'H3Z 2Y7', 'H3Z 2Y7', 1.0];
        yield 'exact, one byte apart' => [new Exact(), 'H3Z 2Y7', 'H3Z 2Y8', 0.0];

        yield 'levenshtein, same' => [new Levenshtein(), 'curie', 'curie', 1.0];
        yield 'levenshtein, kitten' => [new Levenshtein(), 'kitten', 'sitting', 1 - 3 / 7];
        yield 'levenshtein, an accent is one character' => [new Levenshtein(), 'café', 'cafe', 0.75];
        yield 'levenshtein, insertion' => [new Levenshtein(), 'abc', 'abxc', 0.75];
        yield 'levenshtein, deletion at the start' => [new Levenshtein(), 'xabc', 'abc', 0.75];
        yield 'levenshtein, nothing in common' => [new Levenshtein(), 'abc', 'xyz', 0.0];
        yield 'levenshtein, transposition is two edits' => [new Levenshtein(), 'ab', 'ba', 0.0];
        yield 'levenshtein, one empty' => [new Levenshtein(), '', 'abcd', 0.0];
        yield 'levenshtein, substitution in the middle' => [new Levenshtein(), 'flaw', 'lawn', 0.5];

        yield 'jaro-winkler, same' => [new JaroWinkler(), 'MARTHA', 'MARTHA', 1.0];
        yield 'jaro-winkler, martha' => [new JaroWinkler(), 'MARTHA', 'MARHTA', 0.9611111111111111];
        yield 'jaro-winkler, dwayne' => [new JaroWinkler(), 'DWAYNE', 'DUANE', 0.84];
        yield 'jaro-winkler, dixon' => [new JaroWinkler(), 'DIXON', 'DICKSONX', 0.8133333333333332];
        yield 'jaro-winkler, nothing in common' => [new JaroWinkler(), 'abc', 'xyz', 0.0];
        yield 'jaro-winkler, no boost at 0.7 and below' => [new JaroWinkler(), 'abcxyz', 'abcuvw', 2 / 3];
        yield 'jaro-winkler, prefix capped at four' => [new JaroWinkler(), 'abcdefgh', 'abcdefgx', 0.9166666666666666 + 0.4 * (1 - 0.9166666666666666)];
        yield 'jaro-winkler, outside the window' => [new JaroWinkler(), 'abcd', 'dxxa', 0.0];
        yield 'jaro-winkler, one character each' => [new JaroWinkler(), 'a', 'b', 0.0];
        yield 'jaro-winkler, one character matched once' => [new JaroWinkler(), 'a', 'aaaa', 0.75 + 0.1 * 0.25];
        yield 'jaro-winkler, a swap of two is outside a window of 0' => [new JaroWinkler(), 'ab', 'ba', 0.0];
        yield 'jaro-winkler, two away is outside a window of 1' => [new JaroWinkler(), 'abcd', 'cxxx', 0.0];
        yield 'jaro-winkler, one away is inside a window of 1' => [new JaroWinkler(), 'abcd', 'xaxx', 0.5];
        yield 'jaro-winkler, accents are characters' => [new JaroWinkler(), 'été', 'éte', (2 / 3 + 2 / 3 + 1) / 3 + 0.2 * (1 - (2 / 3 + 2 / 3 + 1) / 3)];

        yield 'trigram, same' => [new Trigram(), 'abc', 'abc', 1.0];
        yield 'trigram, one letter apart' => [new Trigram(), 'abc', 'abd', 2 / 6];
        yield 'trigram, nothing in common' => [new Trigram(), 'abc', 'xyz', 0.0];
        yield 'trigram, one character' => [new Trigram(), 'a', 'ab', 1 / 4];
        yield 'trigram, repeated trigrams count once' => [new Trigram(), 'aaaa', 'aaa', 1.0];
        yield 'trigram, three characters, not two' => [new Trigram(), 'a', 'aa', 0.25];
        yield 'trigram, characters, not bytes' => [new Trigram(), 'éa', 'èa', 0.0];

        yield 'token set, same' => [new TokenSet(), 'jean paul', 'jean paul', 1.0];
        yield 'token set, another order' => [new TokenSet(), 'jean paul', 'paul  jean', 1.0];
        yield 'token set, one word apart' => [new TokenSet(), 'a b', 'a c', 1 / 3];
        yield 'token set, words count once' => [new TokenSet(), 'a a b', 'a b', 1.0];
        yield 'token set, nothing in common' => [new TokenSet(), 'a', 'b', 0.0];
        yield 'token set, only unicode spaces' => [new TokenSet(), "\u{A0}", "\u{A0}\u{2003}", 1.0];
        yield 'token set, digits' => [new TokenSet(), '12 rue', '12 avenue', 1 / 3];
    }

    #[DataProvider('known')]
    public function testKnownValues(SimilarityInterface $similarity, string $left, string $right, float $expected): void
    {
        self::assertEqualsWithDelta($expected, $similarity->compare($left, $right), 1e-9);
        self::assertEqualsWithDelta($expected, $similarity->compare($right, $left), 1e-9);
    }

    public function testExactComparesBytes(): void
    {
        self::assertSame(0.0, new Exact()->compare('é', "e\u{301}"));
        self::assertSame(1.0, new Exact()->compare('é', 'é'));
    }

    public function testTheSameValueIsExactlyOne(): void
    {
        foreach ([new Levenshtein(), new JaroWinkler(), new Trigram(), new TokenSet()] as $similarity) {
            self::assertSame(1.0, $similarity->compare('Marie Curie', 'Marie Curie'));
            self::assertSame(1.0, $similarity->compare('a', 'a'));
        }
    }
}
