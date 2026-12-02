<?php

declare(strict_types=1);

namespace Phil\Spaces;

/**
 * The type of a module setting, and of the value a space gives it.
 */
enum SettingType: string
{
    /** A yes or no. */
    case Boolean = 'boolean';

    /** A whole number between two bounds. */
    case Integer = 'integer';

    /** A text up to a length. */
    case Text = 'text';

    /** One value of a fixed list. */
    case Choice = 'choice';
}
