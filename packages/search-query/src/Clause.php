<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

/**
 * One thing a query asks: a `Text`, a `Filter` or a `Label`. A document answers a query when it answers each of its
 * clauses, and none of those excluded.
 */
interface Clause
{
    /** Whether the documents that answer the clause are those left out. */
    public bool $excluded { get; }

    /** Where it was typed; `null` for a clause the application built. */
    public ?Span $span { get; }

    /**
     * The clause as it is typed: read again, it is the same.
     */
    public function write(): string;
}
