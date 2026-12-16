<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Contract;

/**
 * One random salt per day, as privacy-friendly analytics keep them: drawn on the first visit of the day, deleted once
 * the day is over, so a fingerprint can no longer be tied to an address.
 */
interface DailySalts
{
    /**
     * @param string $day the UTC date, `Y-m-d`
     */
    public function saltFor(string $day): string;
}
