<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Contract;

use Closure;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Participation;

/**
 * Where the speakers of each event are kept, with their availability and their link's invitation.
 */
interface ParticipationRepository
{
    /**
     * Adds the participation under the lock of its event, unless the speaker has one there.
     *
     * @return Participation the one kept
     *
     * @throws NotFound when the event is gone
     */
    public function add(Participation $participation): Participation;

    public function get(string $id): ?Participation;

    public function of(string $event, string $speaker): ?Participation;

    public function ofInvitation(string $invitation): ?Participation;

    /**
     * @return list<Participation> in the order they were added
     */
    public function ofEvent(string $event): array;

    /**
     * @return list<Participation> in the order they were added
     */
    public function ofSpeaker(string $speaker): array;

    /**
     * Reads the participation under a write lock, changes it and saves it, in one transaction.
     *
     * @param Closure(Participation): void $change
     *
     * @throws NotFound
     */
    public function change(string $id, Closure $change): Participation;

    public function remove(string $id): bool;
}
