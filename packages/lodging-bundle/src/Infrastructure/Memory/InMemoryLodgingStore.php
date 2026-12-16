<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Memory;

use Override;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\LodgingEvent;
use Phil\LodgingBundle\Domain\ValueObject\Stay;

/**
 * The store in the memory of the process: for tests and demonstrations, everything is gone with the process.
 */
final class InMemoryLodgingStore implements LodgingStore
{
    /** @var array<string, LodgingEvent> */
    private array $events = [];

    /** @var array<string, array<string, Stay>> by event, then guest */
    private array $stays = [];

    /** @var array<string, array<string, BedAssignment>> by event, then guest */
    private array $assignments = [];

    #[Override]
    public function saveEvent(LodgingEvent $event): void
    {
        $this->events[$event->id] = $event;
    }

    #[Override]
    public function event(string $id): ?LodgingEvent
    {
        return $this->events[$id] ?? null;
    }

    #[Override]
    public function events(): array
    {
        return $this->sorted($this->events);
    }

    #[Override]
    public function saveStay(Stay $stay): void
    {
        $this->stays[$stay->event][$stay->guest] = $stay;
    }

    #[Override]
    public function stay(string $event, string $guest): ?Stay
    {
        return $this->stays[$event][$guest] ?? null;
    }

    #[Override]
    public function stays(string $event): array
    {
        return $this->sorted($this->stays[$event] ?? []);
    }

    #[Override]
    public function removeStay(string $event, string $guest): void
    {
        unset($this->stays[$event][$guest], $this->assignments[$event][$guest]);
    }

    #[Override]
    public function saveAssignment(BedAssignment $assignment): void
    {
        $this->assignments[$assignment->event][$assignment->guest] = $assignment;
    }

    #[Override]
    public function assignment(string $event, string $guest): ?BedAssignment
    {
        return $this->assignments[$event][$guest] ?? null;
    }

    #[Override]
    public function assignments(string $event): array
    {
        return $this->sorted($this->assignments[$event] ?? []);
    }

    #[Override]
    public function removeAssignment(string $event, string $guest): void
    {
        unset($this->assignments[$event][$guest]);
    }

    #[Override]
    public function staysOf(string $guest): array
    {
        return $this->ofGuest($this->stays, $guest);
    }

    #[Override]
    public function assignmentsOf(string $guest): array
    {
        return $this->ofGuest($this->assignments, $guest);
    }

    #[Override]
    public function forget(string $guest): void
    {
        foreach (array_keys($this->stays) as $event) {
            unset($this->stays[$event][$guest]);
        }

        foreach (array_keys($this->assignments) as $event) {
            unset($this->assignments[$event][$guest]);
        }
    }

    #[Override]
    public function purge(string $event): void
    {
        unset($this->events[$event], $this->stays[$event], $this->assignments[$event]);
    }

    /**
     * @template T
     *
     * @param array<array-key, T> $byKey
     *
     * @return list<T>
     */
    private function sorted(array $byKey): array
    {
        ksort($byKey, \SORT_STRING);

        return array_values($byKey);
    }

    /**
     * @template T
     *
     * @param array<string, array<string, T>> $byEvent
     *
     * @return list<T>
     */
    private function ofGuest(array $byEvent, string $guest): array
    {
        ksort($byEvent, \SORT_STRING);
        $found = [];

        foreach ($byEvent as $byGuest) {
            if (isset($byGuest[$guest])) {
                $found[] = $byGuest[$guest];
            }
        }

        return $found;
    }
}
