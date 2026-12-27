<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Normalizer;
use Phil\SearchQuery\Clause;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\Filter;
use Phil\SearchQuery\Label;
use Phil\SearchQuery\LabelOperator;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Problem;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\Query;
use Phil\SearchQuery\QueryParser;
use Phil\SearchQuery\Reading\Plain;
use Phil\SearchQuery\Span;
use Phil\SearchQuery\Syntax;
use Phil\SearchQuery\Text;
use Phil\SearchQuery\Value\TextValue;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * "é" in one code point or in two asks the same, and a place stays that of the text as it was typed.
 */
#[CoversNamespace('Phil\SearchQuery')]
final class AccentsTest extends TestCase
{
    /** "é" in two code points. */
    private const string TWO = "e\u{301}";

    /** A letter NFC writes in two code points, though it has one of its own. */
    private const string LONGER_COMPOSED = "\u{958}";

    private const array PIECES = [
        'é', self::TWO, 'à', "ο\u{308}\u{301}", 'ΐ', "\u{1112}\u{1161}\u{11AB}", self::LONGER_COMPOSED, "\u{301}", "\u{37E}", "\u{212A}", "\u{2000}", '🎲', 'a', '5', '2026',
        ' ', '"', '«', '»', '-', '[', ']', '=', '>', '~', ',', '.', '\\', '/', ':', '?', '’',
        'tag:', 'étiquette:', "e\u{301}tiquette:", 'étiqette:', 'type:', 'price:', 'date:', 'in:', 'sort:', 'date',
    ];

    /**
     * @param list<string> $clauses
     */
    #[DataProvider('typedInTwo')]
    public function testWhatIsKeptIsComposed(string $typed, array $clauses): void
    {
        $box = new SearchBox(labels: true);

        self::assertSame([], $box->problems($typed));
        self::assertSame($clauses, $box->clauses($typed));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function typedInTwo(): iterable
    {
        yield 'a word' => [self::TWO.'te', ['éte']];
        yield 'a phrase' => ['"'.self::TWO.'te solo"', ['"éte solo"']];
        yield 'an exclusion' => ['-'.self::TWO.'te', ['-éte']];
        yield 'the name of a field' => [self::TWO.'tiquette:a', ['tag:a']];
        yield 'a value' => ['tag:'.self::TWO.',"b '.self::TWO.'"', ['tag:é,"b é"']];
        yield 'a path' => ['in:'.self::TWO.'/b', ['in:é/b']];
        yield 'a label' => ['['.self::TWO.'='.self::TWO.'] [=a '.self::TWO.']', ['[é=é]', '[=a é]']];
        // NFC turns the Greek question mark into a semicolon.
        yield 'a punctuation mark' => ["jeu\u{37E}", ['jeu']];
    }

    public function testNamesAndChoicesDeclaredInTwoAreFound(): void
    {
        $field = Field::choice('type', ['r'.self::TWO.'cit', 'page'])->named(self::TWO.'tat', 'état')->spelled(['po'.self::TWO.'me' => 'r'.self::TWO.'cit', 'conté' => 'récit']);
        $parser = new QueryParser(new Syntax([$field]));

        self::assertSame(['état'], $field->aliases);
        self::assertSame(['récit', 'page'], $field->choices());

        foreach (['état:récit', self::TWO.'tat:r'.self::TWO.'cit', 'ÉTAT:POÉME', "E\u{301}TAT:POE\u{301}ME", 'type:conte'."\u{301}"] as $typed) {
            $query = $parser->parse($typed);

            self::assertSame([], $query->problems, $typed);
            self::assertSame('type:récit', (string) $query, $typed);
        }

        self::assertTrue($field->accepts(new TextValue('r'.self::TWO.'cit')));
    }

    public function testTheSameChoiceInOneAndInTwoIsOne(): void
    {
        self::assertSame(['é'], Field::choice('type', ['é', self::TWO])->choices());
    }

    /** Accents in another order, a letter folding takes apart, a capital that has no code point of its own. */
    #[DataProvider('equivalentNames')]
    public function testNamesAreComparedHoweverTheirAccentsAreWritten(string $name, string $typed): void
    {
        self::assertSame(Plain::fold($name), Plain::fold($typed));
        self::assertNotNull(new Syntax([Field::text('a')->named($name)])->field($typed));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function equivalentNames(): iterable
    {
        yield ["α\u{313}\u{345}", "α\u{345}\u{313}"];
        yield ['ΐ', "Ϊ\u{301}"];
        yield ["J\u{30C}", 'ǰ'];
    }

    public function testASuggestionCountsLettersNotCodePoints(): void
    {
        $problem = new SearchBox()->read(self::TWO.'tiqu'.self::TWO.'tte:a')->problems[0];

        self::assertSame(ProblemKind::MisspelledField, $problem->kind);
        self::assertSame('étiquette', $problem->parameters['suggestion']);
        self::assertSame(self::TWO.'tiqu'.self::TWO.'tte', $problem->text);
    }

    /** Each of these letters is typed with four code points, the most there is. */
    public function testTheLongestNameTypedInAsManyCodePointsAsThereAre(): void
    {
        $name = str_repeat("\u{1F82}", 64);
        $typed = (string) Normalizer::normalize($name, Normalizer::FORM_D);

        self::assertSame(256, mb_strlen($typed));
        self::assertSame('a:b', (string) new QueryParser(new Syntax([Field::text('a')->named($typed)]))->parse($typed.':b'));
    }

    #[DataProvider('limited')]
    public function testALimitCountsTheTextKept(string $before, string $after): void
    {
        $box = new SearchBox(labels: true, limits: new ParserLimits(valueCharacters: 3));
        $kinds = static fn (string $value): array => array_column($box->read($before.$value.$after)->problems, 'kind');

        self::assertSame([], $kinds(str_repeat(self::TWO, 3)));
        self::assertSame([ProblemKind::ValueTooLong], $kinds(str_repeat(self::TWO, 4)));
        self::assertSame([], $kinds(self::LONGER_COMPOSED));
        self::assertSame([ProblemKind::ValueTooLong], $kinds(self::LONGER_COMPOSED.self::LONGER_COMPOSED));
    }

    /** At the largest limit, a text longer once composed would be refused by the clause itself. */
    #[DataProvider('limited')]
    public function testATextLongerOnceComposedThrowsNothing(string $before, string $after): void
    {
        $box = new SearchBox(labels: true, limits: new ParserLimits(2_000, 100, 100, 500));

        self::assertSame([ProblemKind::ValueTooLong], array_column($box->read($before.str_repeat(self::LONGER_COMPOSED, 251).$after)->problems, 'kind'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function limited(): iterable
    {
        yield 'a word' => ['', ''];
        yield 'a phrase' => ['"', '"'];
        yield 'a value' => ['tag:', ''];
        yield 'a value between quotation marks' => ['tag:"', '"'];
        yield 'a path' => ['in:', ''];
        yield 'the name of a label' => ['[', ']'];
        yield 'the value of a label' => ['[=', ']'];
    }

    public function testAPlaceIsThatOfTheTypedText(): void
    {
        $before = self::TWO.'t'.self::TWO.' 🎲 '.self::TWO.'tiquette:'.self::TWO.' ';
        $typed = $before.'type:'.self::TWO.'x '.self::TWO.' "'.self::TWO;
        $query = new SearchBox()->read($typed);

        self::assertEquals([
            new Problem(ProblemKind::NotAChoice, new Span(27, 3, 28, 3), self::TWO.'x', ['field' => 'type', 'limit' => '100', 'choices' => 'page, news']),
            new Problem(ProblemKind::UnclosedQuote, new Span(34, 1, 35, 1), '"'),
        ], $query->problems);
        self::assertSame([self::TWO.'t'.self::TWO, '🎲', self::TWO.'tiquette:'.self::TWO, self::TWO, '"'.self::TWO], array_map(static fn (Clause $clause): ?string => $clause->span?->of($typed), $query->clauses));
        self::assertSame(['été', '"🎲"', 'tag:é', 'é', 'é'], array_map(static fn (Clause $clause): string => $clause->write(), $query->clauses));
    }

    /** The limit on the whole text counts what was typed, which is what is read. */
    public function testATextIsCutWhereItWasTyped(): void
    {
        $query = new SearchBox(limits: new ParserLimits(characters: 8))->read(self::TWO.'t'.self::TWO.' '.self::TWO.'t'.self::TWO);

        self::assertSame('été', (string) $query);
        self::assertEquals([new Problem(ProblemKind::TooLong, new Span(5, 0, 5, 0), '', ['limit' => '8'])], $query->problems);
    }

    /** Drawn from a fixed seed: a failure is the same on each run. */
    public function testComposedOrNotATextAsksTheSameAndHasTheSameProblems(): void
    {
        $random = new Randomizer(new Mt19937(58));
        $box = new SearchBox(labels: true);

        for ($text = 0; $text < 3_000; ++$text) {
            $typed = '';

            for ($piece = $random->getInt(1, 12); $piece > 0; --$piece) {
                $typed .= self::PIECES[$random->getInt(0, \count(self::PIECES) - 1)];
            }

            $composed = $this->composed($typed);
            $expected = $this->read($box, $composed);

            self::assertSame($expected, $this->read($box, $typed), $typed);
            self::assertSame($expected, $this->read($box, (string) Normalizer::normalize($typed, Normalizer::FORM_D)), $typed);
        }
    }

    public function testClausesBuiltAreComposedToo(): void
    {
        $clauses = [
            Text::word(self::TWO),
            Text::phrase('a '.self::TWO),
            new Filter(Field::path('in'), [new TextValue(self::TWO.'/b')]),
            new Label(self::TWO, LabelOperator::Equal, self::TWO),
        ];

        self::assertSame('é "a é" in:é/b [é=é]', (string) new Query($clauses));
    }

    public function testATextThatIsNotUtf8IsLeftAsItIs(): void
    {
        self::assertSame("\xFF", Plain::composed("\xFF"));
    }

    /**
     * What is asked, and each problem with its text composed; each place is checked against the typed text.
     *
     * @return array{list<array{string, string}>, list<array{ProblemKind, string}>}
     */
    private function read(SearchBox $box, string $typed): array
    {
        $query = $box->read($typed);
        $clauses = [];
        $problems = [];

        foreach ($query->clauses as $clause) {
            self::assertNotNull($clause->span);
            self::assertSame($this->composed($clause->write()), $clause->write(), $typed);
            $clauses[] = [$clause->write(), $this->composed($clause->span->of($typed))];
        }

        foreach ($query->problems as $problem) {
            self::assertSame($problem->text, $problem->span->of($typed), $typed);
            $problems[] = [$problem->kind, $this->composed($problem->text)];
        }

        return [$clauses, $problems];
    }

    private function composed(string $text): string
    {
        return (string) Normalizer::normalize($text, Normalizer::FORM_C);
    }
}
