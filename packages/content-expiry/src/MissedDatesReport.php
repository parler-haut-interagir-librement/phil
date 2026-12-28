<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

/**
 * What a run over the missed dates did.
 */
final readonly class MissedDatesReport
{
    /**
     * @param int $expiries     the expiries planned again, each with a warning to the team
     * @param int $embargoes    the publications planned again at the end of their embargo
     * @param int $publications the publications whose embargo is over, planned at once, each with a warning to the team
     * @param int $unannounced  the warnings a listener failed on
     */
    public function __construct(
        public int $expiries,
        public int $embargoes,
        public int $publications,
        public int $unannounced,
    ) {
    }
}
