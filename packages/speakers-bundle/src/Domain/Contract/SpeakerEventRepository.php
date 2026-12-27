<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Contract;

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
     * Adds the event, or saves its changes.
     */
    public function save(SpeakerEvent $event): void;

    /**
     * Removes an event, its participations, the notes of its rooms, and its talks with all they hold; the files of the
     * slides are the caller's.
     *
     * @return EventRemains|null what is left to clean, `null` when there is no such event
     */
    public function remove(string $id): ?EventRemains;
}
