<?php

declare(strict_types=1);

namespace Phil\WorkshopsBundle\Domain\Contract;

use Phil\WorkshopsBundle\Domain\Model\Registration;

/**
 * Every registration of one participant, for their access and erasure requests. A port of its own, so that an
 * application's `RegistrationRepository` written before it still works.
 */
interface ParticipantRegistrations
{
    /**
     * @return list<Registration> confirmed and cancelled, of every session, in the order they were made
     */
    public function ofParticipant(string $participant): array;

    /**
     * Saves the registrations changed, all or none.
     *
     * @param list<Registration> $registrations
     */
    public function saveAll(array $registrations): void;
}
