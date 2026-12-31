<?php

declare(strict_types=1);

namespace Phil\Availability;

use Override;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Reservation\Interval;

/**
 * Absences held in memory: those of a configuration file, of a test, or already read from a database.
 */
final readonly class AbsenceList implements AbsenceBook
{
    /** @var list<Absence> by start */
    public array $absences;

    public function __construct(Absence ...$absences)
    {
        usort($absences, static fn (Absence $one, Absence $other): int => $one->interval->from <=> $other->interval->from);
        $this->absences = $absences;
    }

    #[Override]
    public function during(string $resourceId, Interval $interval): array
    {
        return array_values(array_filter($this->absences, static fn (Absence $absence): bool => $resourceId === $absence->resourceId && $absence->during($interval)));
    }
}
