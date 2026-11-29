<?php

declare(strict_types=1);

namespace Phil\Milestones;

/**
 * What a goal counts. The library compares whole numbers only: the application turns its own measure into one.
 */
enum CounterKind: string
{
    /** An amount in the smallest unit of its currency, such as cents; the application formats it. */
    case Amount = 'amount';

    /** A number of people: backers, sign-ups, learners enrolled. */
    case People = 'people';

    /** The day of the goal, 1 on the day it starts, as `Counter::dayOf()` gives it. */
    case Day = 'day';

    /** A value an administrator enters by hand, such as hours learned together or pages read. */
    case Entered = 'entered';
}
