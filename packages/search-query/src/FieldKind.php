<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

/**
 * What the values of a field are.
 */
enum FieldKind: string
{
    /** Any text: a tag, an author. */
    case Text = 'text';
    /** One of the values the application lists. */
    case Choice = 'choice';
    /** Yes or no. */
    case Flag = 'flag';
    /** A number, or a range of numbers. */
    case Number = 'number';
    /** A day, a month, a year, or a range of them. */
    case Date = 'date';
    /** A place in a tree, `guides/setup`, and all that is under it. */
    case Path = 'path';
}
