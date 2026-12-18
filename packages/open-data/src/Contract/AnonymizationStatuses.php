<?php

declare(strict_types=1);

namespace Phil\OpenData\Contract;

use DateTimeImmutable;
use Phil\OpenData\AnonymizationStatus;

/**
 * Reads the register of anonymizations the organisation keeps (section 9 of the Québec regulation, chapter A-2.1,
 * r. 0.1), for instance the one of phil/privacy-bundle. The library computes no risk: the register says whether the
 * analysis was done and when it is to be reassessed.
 */
interface AnonymizationStatuses
{
    public function statusOf(string $anonymizationId, DateTimeImmutable $today): AnonymizationStatus;
}
