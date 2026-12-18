<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application\Import;

use DateTimeImmutable;
use Phil\ConventionBundle\Domain\ValueObject\Fee;

/**
 * A session as another platform gives it, before it is matched to the programme: its room and slot by name and time,
 * not yet by identifier. `ProgrammeImport` checks it as `Programme::schedule()` does.
 */
final readonly class ImportedSession
{
    /**
     * @param string      $source   the platform and its own identifier, `tabletop.events:<id>`
     * @param string|null $slotName the name of its slot, when the platform names one
     */
    public function __construct(
        public string $source,
        public string $title,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public string $room,
        public int $tables,
        public int $minSeats,
        public int $maxSeats,
        public ?string $language = null,
        public ?Fee $fee = null,
        public ?string $slotName = null,
    ) {
    }
}
