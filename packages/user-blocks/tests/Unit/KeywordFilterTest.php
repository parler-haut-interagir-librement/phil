<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Unit;

use DateTimeImmutable;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\KeywordFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Keyword::class)]
#[CoversClass(KeywordFilter::class)]
#[CoversClass(InvalidUserBlock::class)]
final class KeywordFilterTest extends TestCase
{
    public function testAKeywordIsTrimmedAndItsWhiteSpaceRunsReadAsOneSpace(): void
    {
        $keyword = new Keyword("  season \t\n finale ");

        self::assertSame('season finale', $keyword->text);
        self::assertTrue($keyword->wholeWord);
        self::assertFalse(new Keyword('spoil', false)->wholeWord);
        self::assertSame(str_repeat('é', 64), new Keyword(str_repeat('é', 64))->text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedKeywords(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => [" \t "];
        yield '65 characters' => [str_repeat('é', 65)];
        yield 'not UTF-8' => ["spoil\xFF"];
        yield 'invisible format character' => ["spo\u{200B}il"];
        yield 'control character' => ["spo\x7Fil"];
    }

    #[DataProvider('refusedKeywords')]
    public function testAKeywordIsShortPrintableText(string $text): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains('A keyword is 1 to 64 characters of printable UTF-8.');

        new Keyword($text);
    }

    public function testAKeywordOfSixtyFourCharactersAfterItsSpacesAreReadIsKept(): void
    {
        self::assertSame(str_repeat('a', 32).' '.str_repeat('b', 31), new Keyword(str_repeat('a', 32)."   \t".str_repeat('b', 31))->text);
    }

    public function testThePatternQuotesTheKeyword(): void
    {
        self::assertSame('a\.b\s+c\/d', new Keyword('a.b c/d', false)->pattern());
        self::assertSame('(?<![\p{L}\p{N}_])cat(?![\p{L}\p{N}_])', new Keyword('cat')->pattern());
    }

    /**
     * @return iterable<string, array{Keyword, string, bool}>
     */
    public static function texts(): iterable
    {
        yield 'whole word alone' => [new Keyword('cat'), 'cat', true];
        yield 'whole word in a sentence' => [new Keyword('cat'), 'I saw a cat.', true];
        yield 'whole word in another case' => [new Keyword('cat'), 'A CAT!', true];
        yield 'whole word inside a word' => [new Keyword('cat'), 'category', false];
        yield 'whole word at the end of a word' => [new Keyword('cat'), 'bobcat', false];
        yield 'whole word before a digit' => [new Keyword('cat'), 'cat9', false];
        yield 'whole word after an underscore' => [new Keyword('cat'), '_cat', false];
        yield 'whole word beside an accented letter' => [new Keyword('cat'), 'écat', false];
        yield 'accented keyword in another case' => [new Keyword('élan'), "Plein d'ÉLAN", true];
        yield 'part of a word' => [new Keyword('spoil', false), 'SPOILERS ahead', true];
        yield 'phrase across a line break' => [new Keyword('season finale'), "the season\n finale", true];
        yield 'phrase broken by a word' => [new Keyword('season finale'), 'season two finale', false];
        yield 'dot is a dot' => [new Keyword('a.b', false), 'axb', false];
        yield 'slash is quoted' => [new Keyword('a/b', false), 'see a/b', true];
    }

    #[DataProvider('texts')]
    public function testAFilterMatchesItsKeywords(Keyword $keyword, string $text, bool $matches): void
    {
        self::assertSame($matches, $this->filter([$keyword])->matches($text));
    }

    public function testAFilterMatchesAnyOfItsKeywords(): void
    {
        $filter = $this->filter([new Keyword('alpha'), new Keyword('beta')]);

        self::assertTrue($filter->matches('only beta here'));
        self::assertTrue($filter->matches('alpha first'));
        self::assertFalse($filter->matches('gamma'));
    }

    #[TestWith(['2026-12-02 09:59:59', true])]
    #[TestWith(['2026-12-02 10:00:00', false])]
    #[TestWith(['2026-12-02 10:00:01', false])]
    public function testAFilterHoldsUntilItEnds(string $moment, bool $active): void
    {
        $filter = new KeywordFilter('01ABC', 'ada', $this->definition([new Keyword('x')]), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02 10:00:00'));

        self::assertSame($active, $filter->isActiveAt(new DateTimeImmutable($moment)));
    }

    public function testAFilterWithoutEndHoldsForGood(): void
    {
        $filter = $this->filter([new Keyword('x')]);

        self::assertTrue($filter->isActiveAt(new DateTimeImmutable('2999-01-01')));
        self::assertSame('01ABC', $filter->id);
        self::assertSame('ada', $filter->owner);
        self::assertNull($filter->until);
    }

    /**
     * @param list<Keyword> $keywords
     */
    private function filter(array $keywords): KeywordFilter
    {
        return new KeywordFilter('01ABC', 'ada', $this->definition($keywords), new DateTimeImmutable('2026-12-01'));
    }

    /**
     * @param list<Keyword> $keywords
     */
    private function definition(array $keywords): FilterDefinition
    {
        return new FilterDefinition('Test', $keywords, [Context::Feed], FilterAction::Hide);
    }
}
