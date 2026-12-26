<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Phil\SearchQuery\Clause;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\Span;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class PlacesTest extends TestCase
{
    /** After "é" in one and in two code points, and after an emoji, which a browser counts as two. */
    public function testAPlaceIsCountedInCharactersAndInBrowserUnits(): void
    {
        $typed = "é e\u{301} 🎲 type:x";
        $span = new SearchBox()->read($typed)->problems[0]->span;

        self::assertEquals(new Span(12, 1, 13, 1), $span);
        self::assertSame('x', $span->of($typed));
        self::assertEquals(new Span(5, 1, 5, 2), new SearchBox()->read($typed)->clauses[2]->span);
    }

    #[DataProvider('typedTexts')]
    public function testAPlaceNamesWhatWasTyped(string $typed): void
    {
        $query = new SearchBox(labels: true)->read($typed);

        self::assertNotSame([], $query->problems);

        foreach ($query->problems as $problem) {
            self::assertSame($problem->text, $problem->span->of($typed));
        }
    }

    /**
     * @return iterable<array{string}>
     */
    public static function typedTexts(): iterable
    {
        yield ['  étés « solo'];
        yield ['-🎲"a type:page,été,x'];
        yield ['é tyqe:page [é!] sort:date sort:title'];
    }

    public function testThePlaceOfEachClause(): void
    {
        $typed = 'dés, -"jeu solo" -tag:a,b tag:"a"b [a]';
        $clauses = new SearchBox(labels: true)->read($typed)->clauses;

        self::assertSame(['dés,', '-"jeu solo"', '-tag:a,b', 'tag:"a"', 'b', '[a]'], array_map(static fn (Clause $clause): ?string => $clause->span?->of($typed), $clauses));
    }

    /**
     * @param list<string> $clauses
     */
    #[DataProvider('longTexts')]
    public function testATextPastTheLimitIsCutBetweenTwoWords(string $typed, array $clauses, int $end): void
    {
        $query = new SearchBox(limits: new ParserLimits(characters: 10))->read($typed);

        self::assertSame($clauses, array_map(static fn (Clause $clause): string => $clause->write(), $query->clauses));
        self::assertSame([ProblemKind::TooLong], array_column($query->problems, 'kind'));
        self::assertSame(['text' => '', 'limit' => '10'], $query->problems[0]->parameters);
        self::assertSame([$end, 0], [$query->problems[0]->span->offset, $query->problems[0]->span->length]);
    }

    /**
     * @return iterable<string, array{string, list<string>, int}>
     */
    public static function longTexts(): iterable
    {
        yield 'within a word' => ['jeux solitaires', ['jeux'], 4];
        yield 'on a space' => ['jeux solos dés', ['jeux', 'solos'], 10];
        yield 'on the last space' => ["jeux solos\u{A0}", ['jeux', 'solos'], 10];
        yield 'within the only word' => ['solitairement', ['solitairem'], 10];
        yield 'within the only word, after spaces' => ['  solitairement', ['solitair'], 10];
        yield 'on the character past the limit' => ['jeux solosx dés', ['jeux'], 4];
        yield 'over two lines' => ["un\ndeux troisième", ['un', 'deux'], 7];
        yield 'within a word of long characters' => [str_repeat("\u{20000}", 11), [str_repeat("\u{20000}", 10)], 10];
    }

    public function testTheWholeTextWithinTheLimit(): void
    {
        self::assertSame([], new SearchBox(limits: new ParserLimits(characters: 10))->problems('jeux solos'));
        self::assertSame([], new SearchBox()->problems('é'.str_repeat(' ', 499)));
        self::assertSame(['too-long()'], new SearchBox()->problems('é'.str_repeat(' ', 500)));
    }
}
