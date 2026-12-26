<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Contract;

use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;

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
}
