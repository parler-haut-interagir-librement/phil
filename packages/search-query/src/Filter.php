<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\Value\FilterValue;

/**
 * A field and the values, any of which a document may have for it: `type:page,chapter`. Excluded, a document has none
 * of them.
 */
final readonly class Filter implements Clause
{
    /** @var non-empty-list<FilterValue> */
    public array $values;

    /**
     * @param list<FilterValue> $values at least one
     */
    public function __construct(
        public Field $field,
        array $values,
        public bool $excluded = false,
        public ?Span $span = null,
    ) {
        if ([] === $values) {
            throw InvalidClause::because(\sprintf('A filter on "%s" has at least one value.', $field->name));
        }

        $max = $field->maxValues(ParserLimits::MAX_VALUES);

        if (\count($values) > $max) {
            throw InvalidClause::because(\sprintf('A filter on "%s" has %d values at most, %d given.', $field->name, $max, \count($values)));
        }

        if ($excluded && $field->single) {
            throw InvalidClause::because(\sprintf('"%s" is an option: it is never excluded.', $field->name));
        }

        foreach ($values as $value) {
            if (!$field->accepts($value)) {
                throw InvalidClause::because(\sprintf('"%s" is not a value of the field "%s".', $value->write(), $field->name));
            }
        }

        $this->values = $values;
    }

    public function write(): string
    {
        return ($this->excluded ? '-' : '').$this->field->name.':'.implode(',', array_map(static fn (FilterValue $value): string => $value->write(), $this->values));
    }
}
