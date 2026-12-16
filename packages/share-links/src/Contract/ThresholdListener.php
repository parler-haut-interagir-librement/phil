<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Contract;

use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\VisitCount;

/**
 * Told once when a link reaches its alert threshold: a private link opened more than expected has likely been passed
 * on.
 */
interface ThresholdListener
{
    public function thresholdReached(ShareLink $link, VisitCount $visits): void;
}
