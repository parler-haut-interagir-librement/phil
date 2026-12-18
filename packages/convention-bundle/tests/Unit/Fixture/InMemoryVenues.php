<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Fixture;

use Override;
use Phil\CalendarBundle\Domain\Model\Venue;
use Phil\CalendarBundle\Domain\Repository\VenueRepository;

/**
 * The calendar's venues in memory.
 */
final class InMemoryVenues implements VenueRepository
{
    /** @var array<string, Venue> */
    private array $venues = [];

    #[Override]
    public function save(Venue $venue): void
    {
        $this->venues[$venue->id] = $venue;
    }

    #[Override]
    public function remove(Venue $venue): void
    {
        unset($this->venues[$venue->id]);
    }

    #[Override]
    public function get(string $id): ?Venue
    {
        return $this->venues[$id] ?? null;
    }

    #[Override]
    public function all(): array
    {
        return array_values($this->venues);
    }

    #[Override]
    public function ofListing(string $kind, string $reference): ?Venue
    {
        return null;
    }
}
