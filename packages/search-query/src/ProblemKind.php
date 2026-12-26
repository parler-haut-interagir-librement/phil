<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

/**
 * Why a part of a typed text was not read as it is. Its values are the keys of the translations.
 */
enum ProblemKind: string
{
    /** The text is not UTF-8, or PCRE gave up on it because `pcre.backtrack_limit` is set very low. */
    case Unreadable = 'unreadable';
    case TooLong = 'too-long';
    case TooManyClauses = 'too-many-clauses';
    case ValueTooLong = 'value-too-long';
    case TooManyValues = 'too-many-values';
    /** The quotation mark is ignored, and what follows it is read. */
    case UnclosedQuote = 'unclosed-quote';
    /** The bracket is ignored, and what follows it is read. */
    case UnclosedBracket = 'unclosed-bracket';
    /** The text is looked for as a word. */
    case MisspelledField = 'misspelled-field';
    case MissingValue = 'missing-value';
    case NotAChoice = 'not-a-choice';
    case NotAFlag = 'not-a-flag';
    case NotANumber = 'not-a-number';
    case NotADate = 'not-a-date';
    case NotAPath = 'not-a-path';
    case ReversedRange = 'reversed-range';
    case RepeatedOption = 'repeated-option';
    case ExcludedOption = 'excluded-option';
    case InvalidLabel = 'invalid-label';

    /**
     * Whether something was left out of the query. When not, the problem is a remark: all of it was read.
     */
    public function leavesOut(): bool
    {
        return match ($this) {
            self::UnclosedQuote, self::UnclosedBracket, self::MisspelledField => false,
            default => true,
        };
    }

    /**
     * The message in English, its parameters between braces.
     */
    public function english(): string
    {
        return match ($this) {
            self::Unreadable => 'This search could not be read.',
            self::TooLong => 'This search is too long: only its first {limit} characters are read.',
            self::TooManyClauses => 'A search has at most {limit} words and filters: the rest is ignored.',
            self::ValueTooLong => 'A word or a value has at most {limit} characters: this one is ignored.',
            self::TooManyValues => 'The number of values of “{field}” is limited to {limit}: the others are ignored.',
            self::UnclosedQuote => 'This quotation mark is never closed.',
            self::UnclosedBracket => 'This bracket is never closed.',
            self::MisspelledField => '“{text}” is not a filter: did you mean “{suggestion}”?',
            self::MissingValue => 'The filter “{field}” has no value. Write it right after the colon, without a space.',
            self::NotAChoice => '“{text}” is not a value of “{field}”. Choose from: {choices}.',
            self::NotAFlag => 'The filter “{field}” is “yes” or “no”.',
            self::NotANumber => '“{text}” is not a number. Write 5, >=5 or 5..10.',
            self::NotADate => '“{text}” is not a date. Write 2026-12-24, 2026-12, >=2026 or 2026-01..2026-06.',
            self::NotAPath => '“{text}” is not a place. Write its parts separated by “/”.',
            self::ReversedRange => 'The range “{text}” ends before it starts.',
            self::RepeatedOption => '“{field}” is given twice: the first is kept.',
            self::ExcludedOption => '“{field}” cannot be excluded.',
            self::InvalidLabel => '“{text}” is not a label. Write [name], [name=value] or [name>5].',
        };
    }
}
