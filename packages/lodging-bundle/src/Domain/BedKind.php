<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain;

/**
 * The kind of a bed: how many it sleeps, and whether it is the upper bunk some guests cannot climb to.
 */
enum BedKind: string
{
    case Single = 'single';
    case Double = 'double';
    case LowerBunk = 'lower_bunk';
    case UpperBunk = 'upper_bunk';
    case Cot = 'cot';

    /**
     * A double bed sleeps two guests who asked to room together; every other bed, one.
     */
    public function sleeps(): int
    {
        return self::Double === $this ? 2 : 1;
    }
}
