<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

/**
 * How the pattern of an entry reads. The values fit a database column.
 */
enum PatternKind: string
{
    /** Whole words, or a phrase of whole words, where `*` stands for any letters inside a word. */
    case Words = 'words';

    /** A regular expression, written without delimiters, matched on the text as it was typed. */
    case Regex = 'regex';
}
