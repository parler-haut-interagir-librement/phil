<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Exception;

/**
 * Why a text is not read as a date, for the application to say it in the person's language.
 */
enum Problem: string
{
    case Empty = 'empty';
    case TooLong = 'too-long';
    case InvalidText = 'invalid-text';
    case UnknownWord = 'unknown-word';
    /** A known word where it means nothing: "next" alone, "until" without "from". */
    case Misplaced = 'misplaced';
    /** Two dates, or the same part named twice. */
    case Contradiction = 'contradiction';
    case NoSuchDate = 'no-such-date';
    /** An hour past 23, or a time skipped by a change to daylight saving time. */
    case NoSuchTime = 'no-such-time';
    case WeekdayMismatch = 'weekday-mismatch';
    /** A time with a period longer than a day: "next week at 7 pm". */
    case TimeWithoutDay = 'time-without-day';
    case EndBeforeStart = 'end-before-start';
    case OutOfRange = 'out-of-range';
    case NoDate = 'no-date';
}
