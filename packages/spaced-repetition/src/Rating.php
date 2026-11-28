<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

/**
 * The learner's answer to a card: forgotten, recalled with difficulty, recalled, recalled easily. The values are those
 * of the published algorithm and of every review log that feeds an optimiser.
 */
enum Rating: int
{
    case Again = 1;
    case Hard = 2;
    case Good = 3;
    case Easy = 4;
}
