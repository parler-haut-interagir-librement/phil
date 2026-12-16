<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

/**
 * What a plan gave: a bed for each guest it placed, the guests it left out and why, and the seed that lets anyone run
 * it again on the same stays and rooms.
 */
final readonly class LodgingPlan
{
    /**
     * @param list<BedAssignment> $assignments in guest identifier order
     * @param list<UnplacedGuest> $unplaced    in guest identifier order
     */
    public function __construct(
        public array $assignments,
        public array $unplaced,
        public string $seed,
    ) {
    }
}
