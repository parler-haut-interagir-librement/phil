<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Contract;

use Closure;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\ValueObject\EventRemains;

/**
 * Where the events speakers are invited to are kept.
 */
interface SpeakerEventRepository
{
    public function get(string $id): ?SpeakerEvent;

    /**
     * @param list<string> $ids
     *
     * @return array<string, SpeakerEvent> by identifier
     */
    public function many(array $ids): array;

    /**
     * @throws InputRefused when another request added the event meanwhile; the entity manager stays open
     */
    public function add(SpeakerEvent $event): SpeakerEvent;

    /**
     * Reads the event under a write lock, changes it and saves it, in one transaction.
     *
     * @param Closure(SpeakerEvent): void $change
     *
     * @throws InputRefused when the change is refused, or another request changed or removed the event since it was read
     */
    public function change(SpeakerEvent $read, Closure $change): SpeakerEvent;

    /**
     * Removes an event, its participations, the notes of its rooms, and its talks with all they hold; the files of the
     * slides are the caller's.
     *
     * @return EventRemains|null what is left to clean, `null` when there is no such event
     */
    public function remove(string $id): ?EventRemains;
}
