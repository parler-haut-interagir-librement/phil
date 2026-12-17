<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application\Import;

use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Exception\ConventionException;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\Slot;

/**
 * Merges a programme read from another platform into this one, and reports what it did.
 *
 * A session is known by its source. A new one is scheduled through `Programme`, in the room of the same name — added
 * with as many tables as the imported sessions in it need, at most 500 — and the slot of the same start and end — added
 * under the platform's name for it, or its times. One imported before is never overwritten: the organisers may have
 * changed it here, and people may have signed up, so a difference is reported, as is a session the platform no longer
 * gives. Each session is scheduled on its own: one refused leaves the others.
 */
final readonly class ProgrammeImport
{
    public function __construct(
        private Programme $programme,
        private ProgrammeStore $store,
    ) {
    }

    public function import(ImportedProgramme $imported): ImportReport
    {
        $created = [];
        $unchanged = [];
        $changed = [];
        $refused = [];
        $seen = [];
        $tablesByRoom = [];

        foreach ($imported->sessions as $session) {
            $tablesByRoom[$session->room] = ($tablesByRoom[$session->room] ?? 0) + $session->tables;
        }

        foreach ($imported->sessions as $session) {
            $seen[$session->source] = $session;
            $known = $this->store->sessionFromSource($session->source);

            if ($known instanceof Session) {
                if ($this->same($known, $session)) {
                    $unchanged[] = $known;
                } else {
                    $changed[] = $known;
                }

                continue;
            }

            try {
                $room = $this->room($session->room, $tablesByRoom[$session->room]);
                $slot = $this->slot($session);
                $created[] = $this->programme->schedule($session->title, $slot->id, $room->id, $session->tables, $session->minSeats, $session->maxSeats, $session->language, $session->fee, $session->source);
            } catch (ConventionException $refusal) {
                $refused[$session->source] = $refusal->getMessage();
            }
        }

        $missing = array_values(array_filter(
            $this->store->sessions(),
            static fn (Session $session): bool => null !== $session->source && str_starts_with($session->source, $imported->prefix) && !isset($seen[$session->source]),
        ));

        return new ImportReport($created, $unchanged, $changed, $missing, $refused, $imported->skipped);
    }

    private function room(string $name, int $tables): Room
    {
        $name = trim($name);

        foreach ($this->store->rooms() as $room) {
            if ($room->name === $name) {
                return $room;
            }
        }

        return $this->programme->addRoom($name, min($tables, Room::MAX_TABLES));
    }

    private function slot(ImportedSession $session): Slot
    {
        foreach ($this->store->slots() as $slot) {
            if ($slot->interval->from === $session->start->getTimestamp() && $slot->interval->until === $session->end->getTimestamp()) {
                return $slot;
            }
        }

        return $this->programme->addSlot($session->slotName ?? $session->start->format('Y-m-d H:i').' – '.$session->end->format('H:i'), $session->start, $session->end);
    }

    private function same(Session $known, ImportedSession $imported): bool
    {
        $slot = $this->store->slot($known->slot);
        $room = $this->store->room($known->room);

        return $known->title === trim($imported->title)
            && $slot?->interval->from === $imported->start->getTimestamp()
            && $slot->interval->until === $imported->end->getTimestamp()
            && $room?->name === trim($imported->room)
            && $known->tables === $imported->tables
            && $known->minSeats === $imported->minSeats
            && $known->maxSeats === $imported->maxSeats
            && $known->language === $imported->language
            && ($imported->fee instanceof Fee ? $imported->fee->equals($known->fee) : !$known->fee instanceof Fee);
    }
}
