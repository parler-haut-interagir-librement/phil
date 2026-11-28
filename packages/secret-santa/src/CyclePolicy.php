<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

/**
 * The shape a draw takes. A loop is a chain of gifts that comes back to its first giver: with a single loop, no small
 * group ends up giving only among itself, and nobody gives to the person who gives to them.
 */
enum CyclePolicy: string
{
    /** One loop through every participant, or no draw. */
    case SingleCycle = 'single';

    /** One loop when the rules allow one within the search budget, otherwise any complete draw. */
    case PreferSingleCycle = 'prefer-single';

    /** Any complete draw: several loops, two people giving to each other included. */
    case AnyCycles = 'any';
}
