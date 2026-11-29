<?php

declare(strict_types=1);

namespace Phil\CustomFields;

/**
 * What a field holds, and so how its input is read and what a formula may do with it.
 */
enum FieldType: string
{
    /** One line of text, 255 characters at most unless `max` says otherwise. */
    case Text = 'text';

    /** Text over several lines, 65,535 characters at most unless `max` says otherwise. */
    case LongText = 'long_text';

    /** A whole number of at most 18 digits. */
    case Integer = 'integer';

    /** A decimal number kept as a string with exactly `scale` decimals, so that it never loses a cent. */
    case Decimal = 'decimal';

    case Boolean = 'boolean';

    /** A calendar date, kept as `YYYY-MM-DD`. */
    case Date = 'date';

    /** One of the field's choices. */
    case Choice = 'choice';

    /** Several of the field's choices, each at most once, in the order given. */
    case MultiChoice = 'multi_choice';

    /** A value the field set computes from its `formula`; nobody enters it. */
    case Formula = 'formula';

    /**
     * Whether a formula may read the field: numbers, booleans and other formulas.
     */
    public function isReadableByFormulas(): bool
    {
        return match ($this) {
            self::Integer, self::Decimal, self::Boolean, self::Formula => true,
            default => false,
        };
    }

    /**
     * Whether an aggregate (`sum`, `avg`, `min`, `max`) of related records may read the field.
     */
    public function isNumeric(): bool
    {
        return match ($this) {
            self::Integer, self::Decimal, self::Formula => true,
            default => false,
        };
    }
}
