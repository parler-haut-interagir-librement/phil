<?php

declare(strict_types=1);

namespace Phil\Assessment\Question;

/**
 * How a question shares its points when an answer is right in part; each type declares those it accepts.
 */
enum PartialCredit: string
{
    /** The points for a fully right answer, none otherwise. */
    case AllOrNothing = 'all_or_nothing';
    /** A share per part right: a pair, a position, a gap, or the credit of the pattern matched or the mark given. */
    case PerPart = 'per_part';
    /** For several choices: the right ones chosen minus the wrong ones, out of the right ones, never below zero. */
    case RightMinusWrong = 'right_minus_wrong';
    /** For an ordering: a share per pair of consecutive items that follow each other as in the right order. */
    case Transitions = 'transitions';
}
