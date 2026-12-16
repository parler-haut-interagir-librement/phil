<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Contract;

use Phil\ShareLinks\VisitCount;

/**
 * Where the openings of the links are counted: one per opening, and each day's distinct fingerprints.
 */
interface VisitStore
{
    /**
     * @param string $day         the UTC date of the opening, `Y-m-d`
     * @param string $fingerprint the visitor of that day, keyed by the day's salt; the same visitor gives another
     *                            fingerprint on another day
     */
    public function record(string $linkId, string $day, string $fingerprint): void;

    public function count(string $linkId): VisitCount;
}
