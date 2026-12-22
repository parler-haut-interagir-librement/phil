<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Tests\Fixtures;

use DateTimeImmutable;
use Override;
use Phil\Shifts\Hours\Punch;
use Phil\ShiftsBundle\Domain\Repository\PunchRepository;

/**
 * The punches of another repository, where another run marks the shifts named completed just before this one does.
 */
final readonly class RacingPunchRepository implements PunchRepository
{
    /**
     * @param list<string> $racing the shifts another run marks first
     */
    public function __construct(
        private PunchRepository $inner,
        private array $racing,
    ) {
    }

    #[Override]
    public function add(Punch $punch, string $recordedBy): bool
    {
        return $this->inner->add($punch, $recordedBy);
    }

    #[Override]
    public function remove(string $shiftId, string $volunteer, DateTimeImmutable $clockedIn): bool
    {
        return $this->inner->remove($shiftId, $volunteer, $clockedIn);
    }

    #[Override]
    public function ofVolunteer(string $volunteer): array
    {
        return $this->inner->ofVolunteer($volunteer);
    }

    #[Override]
    public function ofShift(string $shiftId): array
    {
        return $this->inner->ofShift($shiftId);
    }

    #[Override]
    public function toComplete(DateTimeImmutable $after, DateTimeImmutable $until, int $limit): array
    {
        return $this->inner->toComplete($after, $until, $limit);
    }

    #[Override]
    public function markCompleted(string $shiftId, DateTimeImmutable $at): bool
    {
        if (\in_array($shiftId, $this->racing, true)) {
            $this->inner->markCompleted($shiftId, $at);
        }

        return $this->inner->markCompleted($shiftId, $at);
    }

    #[Override]
    public function eraseVolunteer(string $volunteer): void
    {
        $this->inner->eraseVolunteer($volunteer);
    }
}
