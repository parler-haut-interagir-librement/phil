<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\Shifts\Clearance\Attestation;
use Phil\Shifts\Clearance\BackgroundCheck;

/**
 * The attestations of the volunteers, one per volunteer and kind, and their background checks, one per volunteer:
 * its date and its result only. Each remembers whether its expiry was noticed, which a new one recorded forgets.
 */
interface ClearanceRepository
{
    /**
     * Adds the attestation, or replaces the one of its kind the volunteer has.
     */
    public function saveAttestation(Attestation $attestation): void;

    /**
     * Deletes the attestation of the kind the volunteer has, if any.
     *
     * @return bool whether there was one
     */
    public function removeAttestation(string $volunteer, string $kind): bool;

    /**
     * @return list<Attestation> in the order of their kinds
     *
     * @phpstan-impure
     */
    public function attestationsOf(string $volunteer): array;

    /**
     * Adds the check, or replaces the one the volunteer has.
     */
    public function saveCheck(BackgroundCheck $check): void;

    /**
     * @phpstan-impure
     */
    public function checkOf(string $volunteer): ?BackgroundCheck;

    /**
     * @return list<Attestation> those not noticed yet that expire after the first instant and by the second, the
     *                           earliest first
     *
     * @phpstan-impure
     */
    public function attestationsToNotice(DateTimeImmutable $after, DateTimeImmutable $by, int $limit): array;

    /**
     * @return list<BackgroundCheck> the cleared checks not noticed yet made after the first instant and by the second,
     *                               the earliest first
     *
     * @phpstan-impure
     */
    public function checksToNotice(DateTimeImmutable $after, DateTimeImmutable $by, int $limit): array;

    /**
     * Remembers that the expiry of the volunteer's attestation of the kind, or of their check for
     * `background-check`, was noticed.
     */
    public function markNoticed(string $volunteer, string $kind, DateTimeImmutable $at): void;

    /**
     * Deletes the attestations expired at the instant and the checks made by the cutoff.
     *
     * @return int how many were deleted
     */
    public function purge(DateTimeImmutable $now, DateTimeImmutable $checksMadeBy): int;

    /**
     * Deletes the volunteer's attestations and check.
     */
    public function eraseVolunteer(string $volunteer): void;
}
