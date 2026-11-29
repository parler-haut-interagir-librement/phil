<?php

declare(strict_types=1);

namespace Phil\CustomFields;

/**
 * Why a value was refused, for a message the application words in its own language.
 */
enum ViolationCode: string
{
    /** A required field without a value. */
    case Required = 'required';

    /** A key the field set does not have. */
    case Unknown = 'unknown';

    /** A value of the wrong type or format: not a whole number, not a date, text that is not UTF-8. */
    case Invalid = 'invalid';

    /** Fewer characters or choices than `min`. */
    case TooShort = 'too_short';

    /** More characters or choices than `max`. */
    case TooLong = 'too_long';

    /** A number or a date below `min`. */
    case BelowMinimum = 'below_minimum';

    /** A number or a date above `max`. */
    case AboveMaximum = 'above_maximum';

    /** A value that is not one of the field's choices. */
    case NotAChoice = 'not_a_choice';

    /** A choice given twice. */
    case Duplicate = 'duplicate';

    /** More decimals than the field's `scale`. */
    case TooPrecise = 'too_precise';

    /** A value given for a formula field, which only the field set computes. */
    case Computed = 'computed';
}
