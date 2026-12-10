<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use Phil\SearchConsole\Exception\InvalidQuery;

/**
 * One condition on the rows of a report: a dimension, an operator and an expression. The filters of one query must all
 * hold. A regex is read by Google, in RE2 syntax, 4,096 characters at most.
 */
final readonly class Filter
{
    public const int MAX_EXPRESSION = 4096;

    public function __construct(
        public Dimension $dimension,
        public FilterOperator $operator,
        public string $expression,
    ) {
        if (!$dimension->isFilterable()) {
            throw new InvalidQuery(\sprintf('The %s dimension cannot be filtered: the range bounds it.', $dimension->value));
        }

        if ('' === $expression || \strlen($expression) > self::MAX_EXPRESSION || !mb_check_encoding($expression, 'UTF-8')) {
            throw new InvalidQuery(\sprintf("A filter's expression is UTF-8 text of 1 to %d bytes.", self::MAX_EXPRESSION));
        }
    }

    public static function equals(Dimension $dimension, string $expression): self
    {
        return new self($dimension, FilterOperator::Equals, $expression);
    }

    public static function contains(Dimension $dimension, string $expression): self
    {
        return new self($dimension, FilterOperator::Contains, $expression);
    }

    public static function matches(Dimension $dimension, string $regex): self
    {
        return new self($dimension, FilterOperator::IncludingRegex, $regex);
    }

    /**
     * @return array{dimension: string, operator: string, expression: string}
     */
    public function toArray(): array
    {
        return ['dimension' => $this->dimension->value, 'operator' => $this->operator->value, 'expression' => $this->expression];
    }
}
