<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use DateTimeImmutable;
use Phil\SearchQuery\Clause;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\Filter;
use Phil\SearchQuery\Label;
use Phil\SearchQuery\LabelOperator;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Query;
use Phil\SearchQuery\Text;
use Phil\SearchQuery\Value\DateRange;
use Phil\SearchQuery\Value\FlagValue;
use Phil\SearchQuery\Value\NumberRange;
use Phil\SearchQuery\Value\TextValue;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversNamespace('Phil\SearchQuery')]
final class RoundTripTest extends TestCase
{
    private const array PIECES = [
        '"', '“', '”', '„', '«', '»', '-', "\u{2212}", ' ', "\t", "\u{A0}", "\u{200B}", '[', ']', '=', '<', '>', '!', '~', ',', '.', '..', '\\', '/', ':',
        'a', 'é', "e\u{301}", '5', '1.5', '-0.0', '999999999999999', '.999999', '9007199254.740993', '2026', '2026-02', 'today', '🎲', '?', '…', 'C++', "\0", "'", '’',
        'tag:', 'étiquette:', 'type:', 'solo:', 'price:', 'date:', 'in:', 'sort:', 'page', 'title', 'yes', 'tyqe:',
    ];

    /** Drawn from a fixed seed: a failure is the same on each run. */
    #[DataProvider('labels')]
    public function testAnyQueryReadIsWrittenAndReadAgainTheSame(bool $labels): void
    {
        $random = new Randomizer(new Mt19937(57));
        $box = new SearchBox($labels);
        $roomy = new SearchBox($labels, new ParserLimits(2_000, 100, 100, 500));
        $now = new DateTimeImmutable('2026-12-26');

        for ($text = 0; $text < 3_000; ++$text) {
            $typed = '';

            for ($piece = $random->getInt(1, 12); $piece > 0; --$piece) {
                $typed .= self::PIECES[$random->getInt(0, \count(self::PIECES) - 1)];
            }

            $query = $box->read($typed, $now);
            $again = $roomy->read((string) $query);

            self::assertSame([], $again->problems, $typed);
            self::assertSame($this->asked($query), $this->asked($again), $typed);
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function labels(): iterable
    {
        yield 'with labels' => [true];
        yield 'without labels' => [false];
    }

    #[DataProvider('builtClauses')]
    public function testAQueryBuiltIsReadTheSame(Clause $clause): void
    {
        $query = new Query([$clause]);
        $again = new SearchBox(labels: true)->read((string) $query);

        self::assertSame([], $again->problems);
        self::assertSame($this->asked($query), $this->asked($again));
    }

    /**
     * @return iterable<array{Clause}>
     */
    public static function builtClauses(): iterable
    {
        foreach (['a', '-a', '[a]', 'a,', 'tag:a', '"', '\\', 'a"b\\', '?', '%', 'été', '…', 'a»', '(a)', 'a*'] as $word) {
            yield [Text::word($word)];
            yield [Text::word($word, true)];
            yield [Text::phrase($word.' '.$word)];
            yield [new Filter(Field::text('tag'), [new TextValue($word), new TextValue($word.', b')], true)];
        }

        yield [new Filter(Field::number('price'), [NumberRange::between(-1.5, 2), NumberRange::lessThan(0.000001), NumberRange::moreThan(3)])];
        yield [new Filter(Field::date('date'), [DateRange::until('2026-01-01'), DateRange::on('2026-01-01')])];
        yield [new Filter(Field::flag('solo'), [new FlagValue(false)])];
        yield [new Label('a b', LabelOperator::Different, '=5')];
        yield [new Label(null, LabelOperator::Contains, '~')];
    }

    /**
     * What each clause asks: a word written between quotation marks is read as a phrase, which asks the same.
     *
     * @return list<array{bool, string}>
     */
    private function asked(Query $query): array
    {
        return array_map(static fn (Clause $clause): array => [$clause->excluded, $clause instanceof Text ? $clause->text : $clause->write()], $query->clauses);
    }
}
