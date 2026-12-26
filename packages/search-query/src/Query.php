<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use Phil\SearchQuery\Value\FilterValue;
use Stringable;

/**
 * What a typed text asks, and what the parser could not read of it.
 *
 * It describes a wish, never a right: what a person may see is decided by the application, whatever they typed.
 */
final readonly class Query implements Stringable
{
    /**
     * @param list<Clause>  $clauses  in the order typed
     * @param list<Problem> $problems
     */
    public function __construct(
        public array $clauses = [],
        public array $problems = [],
    ) {
    }

    /**
     * Whether it asks nothing: an empty box, or a text nothing of which was read.
     */
    public function isEmpty(): bool
    {
        return [] === $this->clauses;
    }

    /**
     * Whether everything typed was read. When not, some of it was left out, and the results are not those asked for.
     */
    public function isComplete(): bool
    {
        return !array_any($this->problems, static fn (Problem $problem): bool => $problem->kind->leavesOut());
    }

    /**
     * Whether it only says what to leave out, which finds nearly everything: some engines refuse it. An option of the
     * search, such as its order, counts for nothing.
     */
    public function onlyExcludes(): bool
    {
        $asked = array_filter($this->clauses, static fn (Clause $clause): bool => !$clause instanceof Filter || !$clause->field->single);

        return [] !== $asked && array_all($asked, static fn (Clause $clause): bool => $clause->excluded);
    }

    /**
     * The words and phrases, those excluded among them.
     *
     * @return list<Text>
     */
    public function texts(): array
    {
        return array_values(array_filter($this->clauses, static fn (Clause $clause): bool => $clause instanceof Text));
    }

    /**
     * The words to find, those of the phrases among them and those excluded left out, separated by spaces: for an engine
     * that knows neither.
     */
    public function plainText(): string
    {
        return implode(' ', array_map(static fn (Text $text): string => $text->text, array_filter($this->texts(), static fn (Text $text): bool => !$text->excluded)));
    }

    /**
     * The filters, of one field when it is named.
     *
     * @param ?string $field the name the application declared
     *
     * @return list<Filter>
     */
    public function filters(?string $field = null): array
    {
        return array_values(array_filter($this->clauses, static fn (Clause $clause): bool => $clause instanceof Filter && (null === $field || $clause->field->name === $field)));
    }

    /**
     * @return list<Label>
     */
    public function labels(): array
    {
        return array_values(array_filter($this->clauses, static fn (Clause $clause): bool => $clause instanceof Label));
    }

    /**
     * What is asked of one field: all these values, at least one of those, none of the others.
     */
    public function selection(string $field): Selection
    {
        $all = [];
        $any = [];
        $none = [];

        foreach ($this->filters($field) as $filter) {
            if ($filter->excluded) {
                $none = [...$none, ...$filter->values];
            } elseif (1 === \count($filter->values)) {
                $all[] = $filter->values[0];
            } else {
                $any[] = $filter->values;
            }
        }

        return new Selection($all, $any, $none);
    }

    /**
     * The value of a field declared with `single()`, `null` when it is not given.
     */
    public function option(string $field): ?FilterValue
    {
        return ($this->filters($field)[0] ?? null)?->values[0];
    }

    /**
     * The same query with one more clause, its problems left behind: a link that adds a filter. An option
     * replaces the one already given, which would otherwise be the one kept.
     */
    public function with(Clause $clause): self
    {
        $clauses = $this->clauses;

        if ($clause instanceof Filter && $clause->field->single) {
            $option = $clause->field->name;
            $clauses = array_values(array_filter($clauses, static fn (Clause $given): bool => !$given instanceof Filter || $given->field->name !== $option));
        }

        return new self([...$clauses, $clause]);
    }

    /**
     * The same query without one of its clauses, its problems left behind: a link that removes a filter.
     */
    public function without(Clause $removed): self
    {
        return new self(array_values(array_filter($this->clauses, static fn (Clause $clause): bool => $clause !== $removed)));
    }

    /**
     * The query as it is typed. Read again, it asks the same as long as it fits the limits of the parser: it may be longer
     * than what was typed. A relative date, `today`, is written as the day it was: keep the typed text of a saved search.
     */
    public function __toString(): string
    {
        return implode(' ', array_map(static fn (Clause $clause): string => $clause->write(), $this->clauses));
    }
}
