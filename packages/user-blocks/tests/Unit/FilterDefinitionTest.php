<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Unit;

use Phil\UserBlocks\Context;
use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\Keyword;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(FilterDefinition::class)]
#[CoversClass(Keyword::class)]
#[CoversClass(InvalidUserBlock::class)]
final class FilterDefinitionTest extends TestCase
{
    public function testADefinitionKeepsWhatItIsGiven(): void
    {
        $definition = new FilterDefinition('  Spoilers ', [new Keyword('finale'), new Keyword('spoil', false)], [Context::Feed, Context::Notifications, Context::Feed], FilterAction::Hide, 3600);

        self::assertSame('Spoilers', $definition->title);
        self::assertSame(['finale', 'spoil'], array_map(static fn (Keyword $keyword): string => $keyword->text, $definition->keywords));
        self::assertSame([Context::Feed, Context::Notifications], $definition->contexts);
        self::assertSame(FilterAction::Hide, $definition->action);
        self::assertSame(3600, $definition->expiresIn);
        self::assertTrue($definition->appliesIn(Context::Notifications));
        self::assertFalse($definition->appliesIn(Context::Messages));
    }

    public function testADefinitionWarnsForGoodByDefault(): void
    {
        $definition = new FilterDefinition('T', [new Keyword('x')], [Context::Feed]);

        self::assertSame(FilterAction::Warn, $definition->action);
        self::assertNull($definition->expiresIn);
    }

    public function testTheBoundsAreKept(): void
    {
        $keywords = array_map(static fn (int $i): Keyword => new Keyword('k'.$i), range(1, 30));

        self::assertCount(30, new FilterDefinition(str_repeat('é', 100), $keywords, [Context::Feed], expiresIn: 300)->keywords);
        self::assertSame(315_360_000, new FilterDefinition('T', [new Keyword('x')], [Context::Feed], expiresIn: 315_360_000)->expiresIn);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedTitles(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield '101 characters' => [str_repeat('é', 101)];
        yield 'not UTF-8' => ["T\xFF"];
        yield 'control character' => ["Spoi\nlers"];
    }

    #[DataProvider('refusedTitles')]
    public function testATitleIsShortText(string $title): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains('The title of a filter is 1 to 100 characters of UTF-8, without control characters.');

        new FilterDefinition($title, [new Keyword('x')], [Context::Feed]);
    }

    public function testATitleMayHoldCharactersWhoseBytesLookLikeControlCodes(): void
    {
        self::assertSame('Āā', new FilterDefinition('Āā', [new Keyword('x')], [Context::Feed])->title);
    }

    public function testAFilterReadFromAnArrayKeepsThirtyKeywordsAndEveryContext(): void
    {
        $definition = FilterDefinition::fromArray([
            'title' => 'T',
            'keywords' => array_map(static fn (int $i): string => 'k'.$i, range(1, 30)),
            'contexts' => array_map(static fn (Context $context): string => $context->value, Context::cases()),
        ]);

        self::assertCount(30, $definition->keywords);
        self::assertSame(Context::cases(), $definition->contexts);
    }

    public function testAFilterHasAtLeastOneKeyword(): void
    {
        $this->expectExceptionMessageIsOrContains('A filter looks for 1 to 30 keywords.');

        new FilterDefinition('T', [], [Context::Feed]);
    }

    public function testAFilterHasAtMostThirtyKeywords(): void
    {
        $this->expectExceptionMessageIsOrContains('A filter looks for 1 to 30 keywords.');

        new FilterDefinition('T', array_map(static fn (int $i): Keyword => new Keyword('k'.$i), range(1, 31)), [Context::Feed]);
    }

    public function testAKeywordIsNamedOnceWhateverItsCase(): void
    {
        $this->expectExceptionMessageIsOrContains('The keyword "ÉLAN" is named twice.');

        new FilterDefinition('T', [new Keyword('élan'), new Keyword('ÉLAN', false)], [Context::Feed]);
    }

    public function testAFilterAppliesSomewhere(): void
    {
        $this->expectExceptionMessageIsOrContains('A filter applies in at least one context.');

        new FilterDefinition('T', [new Keyword('x')], []);
    }

    #[TestWith([299])]
    #[TestWith([0])]
    #[TestWith([-300])]
    #[TestWith([315_360_001])]
    public function testAFilterThatExpiresLastsBetweenFiveMinutesAndTenYears(int $seconds): void
    {
        $this->expectExceptionMessageIsOrContains('A filter that expires lasts 300 to 315360000 seconds.');

        new FilterDefinition('T', [new Keyword('x')], [Context::Feed], expiresIn: $seconds);
    }

    public function testADefinitionIsReadFromAnArray(): void
    {
        $definition = FilterDefinition::fromArray([
            'title' => 'Spoilers',
            'keywords' => ['finale', ['keyword' => 'spoil', 'whole_word' => false], ['keyword' => 'ending']],
            'contexts' => ['feed', 'notifications'],
            'action' => 'hide',
            'expires_in' => 86_400,
        ]);

        self::assertSame([
            'title' => 'Spoilers',
            'keywords' => [
                ['keyword' => 'finale', 'whole_word' => true],
                ['keyword' => 'spoil', 'whole_word' => false],
                ['keyword' => 'ending', 'whole_word' => true],
            ],
            'contexts' => ['feed', 'notifications'],
            'action' => 'hide',
            'expires_in' => 86_400,
        ], $definition->toArray());
        self::assertEquals($definition, FilterDefinition::fromArray($definition->toArray()));
    }

    public function testTheActionAndTheEndAreOptional(): void
    {
        $definition = FilterDefinition::fromArray(['title' => 'T', 'keywords' => ['x'], 'contexts' => ['messages']]);

        self::assertSame(FilterAction::Warn, $definition->action);
        self::assertNull($definition->expiresIn);
        self::assertNull(FilterDefinition::fromArray(['title' => 'T', 'keywords' => ['x'], 'contexts' => ['feed'], 'expires_in' => null])->expiresIn);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function refusedArrays(): iterable
    {
        $valid = ['title' => 'T', 'keywords' => ['x'], 'contexts' => ['feed']];

        yield 'unknown key' => [[...$valid, 'colour' => 'red'], 'A filter takes only the keys: title, keywords, contexts, action, expires_in.'];
        yield 'numeric key' => [[...$valid, 0 => 'x'], 'A filter takes only the keys: title, keywords, contexts, action, expires_in.'];
        yield 'no title' => [['keywords' => ['x'], 'contexts' => ['feed']], 'The "title" of a filter is a string.'];
        yield 'title not a string' => [[...$valid, 'title' => 7], 'The "title" of a filter is a string.'];
        yield 'no keywords' => [['title' => 'T', 'contexts' => ['feed']], 'The "keywords" of a filter are a list of 1 to 30 keywords.'];
        yield 'keywords not a list' => [[...$valid, 'keywords' => ['a' => 'x']], 'The "keywords" of a filter are a list of 1 to 30 keywords.'];
        yield 'keywords a string' => [[...$valid, 'keywords' => 'x'], 'The "keywords" of a filter are a list of 1 to 30 keywords.'];
        yield '31 keywords' => [[...$valid, 'keywords' => array_map(static fn (int $i): string => 'k'.$i, range(1, 31))], 'The "keywords" of a filter are a list of 1 to 30 keywords.'];
        yield 'keyword a number' => [[...$valid, 'keywords' => [7]], 'A keyword is a string, or {keyword, whole_word}.'];
        yield 'keyword without text' => [[...$valid, 'keywords' => [['whole_word' => true]]], 'A keyword is a string, or {keyword, whole_word}.'];
        yield 'keyword text a number' => [[...$valid, 'keywords' => [['keyword' => 7]]], 'A keyword is a string, or {keyword, whole_word}.'];
        yield 'whole word a string' => [[...$valid, 'keywords' => [['keyword' => 'x', 'whole_word' => 'yes']]], 'A keyword is a string, or {keyword, whole_word}.'];
        yield 'keyword unknown key' => [[...$valid, 'keywords' => [['keyword' => 'x', 'regex' => true]]], 'A keyword takes only the keys: keyword, whole_word.'];
        yield 'no contexts' => [['title' => 'T', 'keywords' => ['x']], 'The "contexts" of a filter are a list of: feed, discussion, notifications, messages, profiles.'];
        yield 'contexts not a list' => [[...$valid, 'contexts' => ['a' => 'feed']], 'The "contexts" of a filter are a list of: feed, discussion, notifications, messages, profiles.'];
        yield 'six contexts' => [[...$valid, 'contexts' => ['feed', 'feed', 'feed', 'feed', 'feed', 'feed']], 'The "contexts" of a filter are a list of: feed, discussion, notifications, messages, profiles.'];
        yield 'unknown context' => [[...$valid, 'contexts' => ['home']], 'A context is one of: feed, discussion, notifications, messages, profiles.'];
        yield 'context a number' => [[...$valid, 'contexts' => [1]], 'A context is one of: feed, discussion, notifications, messages, profiles.'];
        yield 'unknown action' => [[...$valid, 'action' => 'delete'], 'The "action" of a filter is one of: warn, hide.'];
        yield 'action a number' => [[...$valid, 'action' => 1], 'The "action" of a filter is one of: warn, hide.'];
        yield 'end a string' => [[...$valid, 'expires_in' => '3600'], 'The "expires_in" of a filter is a number of seconds, or null.'];
        yield 'empty contexts' => [[...$valid, 'contexts' => []], 'A filter applies in at least one context.'];
        yield 'empty keywords' => [[...$valid, 'keywords' => []], 'A filter looks for 1 to 30 keywords.'];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('refusedArrays')]
    public function testAnArrayIsReadStrictly(array $data, string $message): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains($message);

        FilterDefinition::fromArray($data);
    }
}
