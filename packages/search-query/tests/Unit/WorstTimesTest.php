<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Phil\SearchQuery\Field;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\QueryParser;
use Phil\SearchQuery\Syntax;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Covers nothing, so that Infection does not replay the slowest texts for each mutant.
 */
#[CoversNothing]
final class WorstTimesTest extends TestCase
{
    /**
     * The worst texts at the largest limits. The bound is some fifty times what they take: a cost that grows with the
     * square of a text twice over is far past it.
     */
    #[DataProvider('repeated')]
    public function testNoTextTakesLong(string $repeated): void
    {
        $box = new SearchBox(labels: true, limits: new ParserLimits(ParserLimits::MAX_CHARACTERS, ParserLimits::MAX_CLAUSES, ParserLimits::MAX_VALUES, ParserLimits::MAX_VALUE_CHARACTERS));
        $start = hrtime(true);

        foreach (['', 'tag:', 'price:', '"', '-'] as $before) {
            foreach (['', 'x', ' ', '"'] as $after) {
                $query = $box->read(mb_substr($before.str_repeat($repeated, ParserLimits::MAX_CHARACTERS), 0, ParserLimits::MAX_CHARACTERS - 1).$after);

                self::assertLessThanOrEqual(ParserLimits::MAX_CLAUSES, \count($query->clauses));
                self::assertLessThanOrEqual(ParserLimits::MAX_CHARACTERS, \count($query->problems));
            }
        }

        self::assertLessThan(20.0, (hrtime(true) - $start) / 1e9);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function repeated(): iterable
    {
        foreach (['"', '«', '„', '[', '[a', 'a:', 'tag:', 'tag:«', 'tyqe:a ', '\\', '\\"', '-', '-«', ',', 'x,', '.', '5', 'a', '🎲', "e\u{301}", "e\u{301}:a ", "\u{958}", "\u{301}", "\u{316}\u{301}"] as $repeated) {
            yield $repeated => [$repeated];
        }
    }

    /** As many names as a syntax may have, each compared with each misspelled name. */
    public function testSuggestionsAreBounded(): void
    {
        $fields = [];

        for ($field = 0; $field < Syntax::MAX_FIELDS; ++$field) {
            $aliases = [];

            for ($alias = 0; $alias < Field::MAX_ALIASES; ++$alias) {
                $aliases[] = str_pad('é'.$field.'-'.$alias.'-', 60, 'x');
            }

            $fields[] = Field::text('field_'.$field)->named(...$aliases);
        }

        $start = hrtime(true);
        $query = new QueryParser(new Syntax($fields), new ParserLimits(2_000, 100))->parse(str_repeat(str_repeat('y', 17).':a ', 100));

        self::assertCount(100, $query->clauses);
        self::assertLessThan(20.0, (hrtime(true) - $start) / 1e9);
    }
}
