<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Phil\SearchQuery\Text;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class PhrasesTest extends TestCase
{
    /**
     * @param list<string> $clauses
     */
    #[DataProvider('typedPhrases')]
    public function testPhrases(string $typed, array $clauses): void
    {
        $box = new SearchBox();

        self::assertSame($clauses, $box->clauses($typed));
        self::assertSame([], $box->problems($typed));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function typedPhrases(): iterable
    {
        yield 'straight marks' => ['"jeu solo"', ['"jeu solo"']];
        yield 'curly marks' => ['“jeu solo”', ['"jeu solo"']];
        yield 'low marks' => ['„jeu solo“', ['"jeu solo"']];
        yield 'low marks closed the other way' => ['„jeu solo”', ['"jeu solo"']];
        yield 'French marks' => ["«\u{A0}jeu solo\u{A0}»", ['"jeu solo"']];
        yield 'a curly mark a phone closes with a straight one' => ['“jeu solo"', ['"jeu solo"']];
        yield 'an excluded phrase' => ['-"jeu solo"', ['-"jeu solo"']];
        yield 'a mark inside, escaped' => ['"un \"dé\" ici"', ['"un \"dé\" ici"']];
        yield 'a French mark inside, escaped' => ['«un \» ici»', ['"un » ici"']];
        yield 'a backslash inside, escaped' => ['"C:\\\\"', ['"C:\\\\"']];
        yield 'a backslash that escapes nothing' => ['"a\b"', ['"a\\\\b"']];
        yield 'spaces and line breaks inside' => ["\" jeu \t\n solo \"", ['"jeu solo"']];
        yield 'nothing inside' => ['"" "  " dés', ['dés']];
        yield 'two phrases that touch' => ['"a b""c d"', ['"a b"', '"c d"']];
        yield 'a phrase that touches words' => ['un"deux trois"quatre', ['un', '"deux trois"', 'quatre']];
    }

    public function testAPhraseIsNoWord(): void
    {
        $text = new SearchBox()->read('"dés"')->clauses[0];

        self::assertInstanceOf(Text::class, $text);
        self::assertTrue($text->phrase);
        self::assertSame('"dés"', $text->write());
    }

    public function testTheLongestPhrase(): void
    {
        $box = new SearchBox();
        $longest = '"'.str_repeat('é', 100).'"';

        self::assertSame([$longest], $box->clauses($longest));
        self::assertSame(['value-too-long("a'.str_repeat('é', 100).'")'], $box->problems('"a'.str_repeat('é', 100).'" dés'));
        self::assertSame(['dés'], $box->clauses('"a'.str_repeat('é', 100).'" dés'));
    }

    /**
     * @param list<string> $clauses
     * @param list<string> $problems
     */
    #[DataProvider('marksNeverClosed')]
    public function testAMarkNeverClosedCostsOnlyItself(string $typed, array $clauses, array $problems): void
    {
        $box = new SearchBox();

        self::assertSame($clauses, $box->clauses($typed));
        self::assertSame($problems, $box->problems($typed));
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function marksNeverClosed(): iterable
    {
        yield 'at the start' => ['"solo type:page', ['solo', 'type:page'], ['unclosed-quote(")']];
        yield 'in the middle' => ['un "solo type:page', ['un', 'solo', 'type:page'], ['unclosed-quote(")']];
        yield 'within a word' => ['un«solo', ['un', 'solo'], ['unclosed-quote(«)']];
        yield 'at the end' => ['solo type:page "', ['solo', 'type:page'], ['unclosed-quote(")']];
        yield 'twice' => ['«« solo', ['solo'], ['unclosed-quote(«)', 'unclosed-quote(«)']];
        yield 'after a hyphen' => ['-"solo type:page', ['-solo', 'type:page'], ['unclosed-quote(")']];
        yield 'after a hyphen, before a space' => ['-« solo jeu', ['-solo', 'jeu'], ['unclosed-quote(«)']];
        yield 'after a hyphen, before a closing mark' => ['-"” solo jeu', ['-solo', 'jeu'], ['unclosed-quote(")']];
        yield 'after a hyphen, at the end' => ['-«', [], ['unclosed-quote(«)']];
        yield 'after a field' => ['tag:"solo type:page', ['tag:solo', 'type:page'], ['unclosed-quote(")']];
        yield 'twice after a field' => ['tag:««solo', ['tag:solo'], ['unclosed-quote(«)', 'unclosed-quote(«)']];
        yield 'after an excluded field, before a space' => ['-tag:« solo jeu', ['-tag:solo', 'jeu'], ['unclosed-quote(«)']];
        yield 'closed only by an escaped mark' => ['"C:\"', ['"C:\\\\"'], ['unclosed-quote(")', 'unclosed-quote(")']];
    }

    /** A known shortcoming: the filter is lost, and the word is looked for. */
    public function testAFieldBeforeAFrenchMarkNeverClosedLosesItsValue(): void
    {
        self::assertSame(['jeu'], new SearchBox()->clauses('tag:« jeu'));
        self::assertSame(['unclosed-quote(«)', 'missing-value(tag:«)'], new SearchBox()->problems('tag:« jeu'));
    }
}
