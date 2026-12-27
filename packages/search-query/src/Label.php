<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\Reading\Pattern;
use Phil\SearchQuery\Reading\Plain;

/**
 * A label people put on documents under names of their own, with a value or not: `[draft]`, `[level>5]`, `[=urgent]`
 * for the value of any label. Its name is not declared, unlike that of a field. The accents of both are in one code point
 * when there is one (NFC).
 */
final readonly class Label implements Clause
{
    private const string NUMBER = '/^-?\d{1,15}(?:\.\d{1,6})?$/D';

    public ?string $name;

    public ?string $value;

    /**
     * @param ?string $name the label, `null` for any
     */
    public function __construct(
        ?string $name,
        public ?LabelOperator $operator = null,
        ?string $value = null,
        public bool $excluded = false,
        public ?Span $span = null,
    ) {
        $this->name = null === $name ? null : Plain::composed($name);
        $this->value = null === $value ? null : Plain::composed($value);
        $fault = self::fault($this->name, $operator, $this->value);

        if (null !== $fault) {
            throw InvalidClause::because($fault);
        }
    }

    /**
     * The value as a number, `null` when it is not one. Always a number after `<`, `<=`, `>` and `>=`.
     */
    public function number(): int|float|null
    {
        if (!self::isNumber($this->value)) {
            return null;
        }

        return str_contains($this->value, '.') ? (float) $this->value : (int) $this->value;
    }

    public function write(): string
    {
        return ($this->excluded ? '-' : '').'['.$this->name.$this->operator?->value.$this->value.']';
    }

    /**
     * What is wrong with a label, `null` when nothing is.
     *
     * @internal
     */
    public static function fault(?string $name, ?LabelOperator $operator, ?string $value): ?string
    {
        return match (true) {
            null === $name && !$operator instanceof LabelOperator => 'A label has a name, a value, or both.',
            (!$operator instanceof LabelOperator) !== (null === $value) => 'A label has an operator and a value, or neither.',
            null !== $name && (!Plain::isPlain($name) || false !== strpbrk($name, '[]=<>!~')) => 'The name of a label is a text without brackets, "=", "<", ">", "!" or "~".',
            null !== $value && (!Plain::isPlain($value) || false !== strpbrk($value, '[]')) => 'The value of a label is a text without brackets.',
            !$operator instanceof LabelOperator || !$operator->isOrdering() => null,
            null === $name => 'A label compared by order has a name.',
            !self::isNumber($value) => 'A label compared by order has a number as its value.',
            default => null,
        };
    }

    /**
     * @phpstan-assert-if-true !null $value
     */
    private static function isNumber(?string $value): bool
    {
        return null !== $value && null !== Pattern::match(self::NUMBER, $value);
    }
}
