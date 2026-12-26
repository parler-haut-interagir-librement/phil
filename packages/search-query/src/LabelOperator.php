<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

/**
 * How the value of a label is compared.
 */
enum LabelOperator: string
{
    case Equal = '=';
    case Different = '!=';
    case Less = '<';
    case AtMost = '<=';
    case More = '>';
    case AtLeast = '>=';
    /** The value of the label holds the text. */
    case Contains = '~';

    /**
     * Whether it compares numbers.
     */
    public function isOrdering(): bool
    {
        return match ($this) {
            self::Less, self::AtMost, self::More, self::AtLeast => true,
            self::Equal, self::Different, self::Contains => false,
        };
    }
}
