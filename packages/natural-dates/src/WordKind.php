<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

/**
 * What a word of a language means to the reader.
 */
enum WordKind
{
    case Weekday;
    case Month;
    case Number;
    case Ordinal;
    case DayOffset;
    case Now;
    case Next;
    case Last;
    case This;
    case Unit;
    /** Before an amount: "in 3 days", "dans 3 jours". */
    case In;
    /** After an amount: "3 days ago". */
    case Ago;
    /** Before an amount: "il y a 3 jours". */
    case AgoBefore;
    case PartOfDay;
    case Season;
    case Early;
    case Mid;
    case Late;
    /** Widens the date after it to its week: "the week of November 16". */
    case WeekOf;
    /** Opens an interval: "from", "de", "du", "entre". */
    case Opener;
    /** Closes an interval: "to", "au", "et". */
    case Closer;
    /** Before an hour: "at 7", "à 19 h". */
    case At;
    case Time;
    case Filler;
    /** An ISO 8601 date, read by the tokenizer. */
    case Date;
    /** A dash between two dates, read by the tokenizer. */
    case Dash;
}
