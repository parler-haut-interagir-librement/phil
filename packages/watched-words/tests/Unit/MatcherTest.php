<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use Phil\WatchedWords\Internal\Folder;
use Phil\WatchedWords\Internal\Matcher;
use Phil\WatchedWords\Internal\PatternWord;
use Phil\WatchedWords\Internal\TextWord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Matcher::class)]
#[CoversClass(PatternWord::class)]
#[CoversClass(TextWord::class)]
#[UsesClass(Folder::class)]
final class MatcherTest extends TestCase
{
    public function testAWordWithoutStarIsLookedUpByItsLetters(): void
    {
        $word = $this->pattern('cool');

        self::assertSame('col', $word->key);
        self::assertSame(['col'], $word->fragments);
        self::assertNull($this->pattern('c*l')->key);
        self::assertSame(['c', 'l'], $this->pattern('*c*l*')->fragments);
        self::assertSame([], $this->pattern('*')->fragments);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function globs(): iterable
    {
        yield 'same word' => ['cool', 'cool', true];
        yield 'more repeats' => ['cool', 'cooool', true];
        yield 'fewer repeats' => ['cool', 'col', false];
        yield 'other letter' => ['cool', 'coal', false];
        yield 'longer text' => ['cool', 'cools', false];
        yield 'shorter text' => ['cool', 'coo', false];
        yield 'star alone' => ['*', 'anything', true];
        yield 'star alone on nothing' => ['*', '', true];
        yield 'leading star' => ['*ass', 'badass', true];
        yield 'leading star, trailing letters' => ['*ass', 'assess', false];
        yield 'trailing star' => ['ass*', 'assess', true];
        yield 'inner star' => ['a*c', 'abbbc', true];
        yield 'inner star on nothing' => ['a*c', 'ac', true];
        yield 'inner star, wrong end' => ['a*c', 'abcd', false];
        yield 'both stars' => ['*cunt*', 'scunthorpe', true];
        yield 'stars needing a retry' => ['*ab*ab', 'aabxabab', true];
        yield 'retry past the end' => ['*aab', 'abaa', false];
        yield 'empty text' => ['a', '', false];
        yield 'trailing stars' => ['a**', 'a', true];
        yield 'no star, no retry' => ['ab', 'acb', false];
        yield 'no star, extra tail' => ['ab', 'abc', false];
    }

    #[DataProvider('globs')]
    public function testMatchesWordsWithStars(string $pattern, string $text, bool $matches): void
    {
        self::assertSame($matches, $this->pattern($pattern)->matches(Folder::elements($text, true)));
    }

    public function testFindsPhrasesInTheOrderOfTheWordsThenOfThePatterns(): void
    {
        $matcher = new Matcher([
            3 => [$this->pattern('bad'), $this->pattern('day')],
            5 => [$this->pattern('*d')],
            7 => [$this->pattern('bad')],
            9 => [$this->pattern('day'), $this->pattern('*')],
        ], false);

        self::assertSame(
            [[3, 0, 1], [5, 0, 0], [7, 0, 0]],
            iterator_to_array($matcher->find($this->text('bad day')), false),
        );
        self::assertSame([[9, 1, 2], [3, 2, 3], [5, 2, 2], [7, 2, 2]], iterator_to_array($matcher->find($this->text('a day bad day')), false));
    }

    public function testAStarredPatternIsTriedOnlyOnWordsHoldingItsLetters(): void
    {
        $matcher = new Matcher([[$this->pattern('*ab*cd')]], false);

        self::assertSame([[0, 1, 1]], iterator_to_array($matcher->find($this->text('abd xabycd cdab')), false));
    }

    public function testComparesTheRawFormWhenAsked(): void
    {
        $raw = new Matcher([[new PatternWord(Folder::elements('NASA', false))]], true);
        $words = [
            new TextWord(0, 4, Folder::elements('nasa', true), 'nasa', Folder::elements('nasa', false), 'nasa'),
            new TextWord(5, 4, Folder::elements('nasa', true), 'nasa', Folder::elements('NASA', false), 'NASA'),
        ];

        self::assertSame([[0, 1, 1]], iterator_to_array($raw->find($words), false));
    }

    private function pattern(string $word): PatternWord
    {
        return new PatternWord(Folder::elements($word, true));
    }

    /**
     * @return list<TextWord>
     */
    private function text(string $text): array
    {
        $words = [];

        foreach (Folder::words($text) ?? [] as [$word, $offset]) {
            $elements = Folder::elements($word, true);
            $words[] = new TextWord($offset, \strlen($word), $elements, implode('', array_column($elements, 0)), [], '');
        }

        return $words;
    }
}
