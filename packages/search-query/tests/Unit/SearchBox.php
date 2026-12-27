<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use DateTimeInterface;
use Phil\SearchQuery\Clause;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Problem;
use Phil\SearchQuery\Query;
use Phil\SearchQuery\QueryParser;
use Phil\SearchQuery\Syntax;

/**
 * A search box with one field of each kind, and what it reads, written so that a test compares it at a glance.
 */
final readonly class SearchBox
{
    private QueryParser $parser;

    public function __construct(bool $labels = false, ParserLimits $limits = new ParserLimits())
    {
        $this->parser = new QueryParser(new Syntax([
            Field::text('tag')->named('étiquette'),
            Field::choice('type', ['page', 'news'])->spelled(['nouvelle' => 'news']),
            Field::flag('solo'),
            Field::number('price'),
            Field::date('date'),
            Field::path('in'),
            Field::choice('sort', ['date', 'title'])->single(),
        ], $labels), $limits);
    }

    public function read(string $typed, ?DateTimeInterface $now = null): Query
    {
        return $this->parser->parse($typed, $now);
    }

    /**
     * @return list<string> each clause as it is written
     */
    public function clauses(string $typed, ?DateTimeInterface $now = null): array
    {
        return array_map(static fn (Clause $clause): string => $clause->write(), $this->read($typed, $now)->clauses);
    }

    /**
     * @return list<string> each problem as `kind(text)`
     */
    public function problems(string $typed, ?DateTimeInterface $now = null): array
    {
        return array_map(static fn (Problem $problem): string => $problem->kind->value.'('.$problem->text.')', $this->read($typed, $now)->problems);
    }
}
