<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Application;

use DateTimeImmutable;
use Phil\Shifts\Clearance\Attestation;
use Phil\Shifts\Clearance\BackgroundCheck;
use Phil\Shifts\Clearance\CheckResult;
use Phil\Shifts\Clearance\ExpiryNotice;
use Phil\Shifts\Clearance\Requirements;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Exception\ShiftRefused;
use Phil\Shifts\Shift\Shift;
use Phil\ShiftsBundle\Domain\Repository\ClearanceRepository;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * What the roles ask of volunteers, as the configuration lists it: attestations valid for the whole shift and, for a
 * role that works with minors, a cleared background check. A volunteer joins a shift — by signing up, by interest, by
 * assignment or by the swap board — only with them; a coordinator does not override it.
 *
 * Of a background check, only its date and its result are kept. Run daily, `notify()` dispatches an ExpiryNotice once
 * for each attestation and cleared check that expires within the days of notice, and `purge()` deletes those expired:
 * a volunteer then records a new one.
 */
final readonly class Attestations
{
    /** The notices one run dispatches at most; the next run takes the rest. */
    public const int NOTICES = 500;

    public function __construct(
        private ClearanceRepository $clearances,
        private ClockInterface $clock,
        private Requirements $requirements = new Requirements(),
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    public function requirements(): Requirements
    {
        return $this->requirements;
    }

    /**
     * Records an attestation a coordinator saw, or its renewal.
     *
     * @throws InvalidShift when a value is refused
     */
    public function record(string $volunteer, string $kind, DateTimeImmutable $issuedAt, DateTimeImmutable $expiresAt): Attestation
    {
        $attestation = new Attestation($volunteer, $kind, $issuedAt, $expiresAt);
        $this->clearances->saveAttestation($attestation);

        return $attestation;
    }

    /**
     * Deletes an attestation withdrawn before its expiry; whoever held it no longer joins the shifts that ask it, and
     * is not taken off those they hold.
     *
     * @return bool whether the volunteer had one of that kind
     */
    public function revoke(string $volunteer, string $kind): bool
    {
        return $this->clearances->removeAttestation($volunteer, $kind);
    }

    /**
     * Records the date and the result of a background check, which replace those of the previous one.
     *
     * @throws InvalidShift when the volunteer is not an identifier, or the check is dated after now
     */
    public function recordCheck(string $volunteer, DateTimeImmutable $checkedAt, CheckResult $result): BackgroundCheck
    {
        if ($checkedAt > $this->clock->now()) {
            throw InvalidShift::because('A background check is recorded once it was made.');
        }

        $check = new BackgroundCheck($volunteer, $checkedAt, $result);
        $this->clearances->saveCheck($check);

        return $check;
    }

    /**
     * @return list<Attestation>
     *
     * @phpstan-impure
     */
    public function attestationsOf(string $volunteer): array
    {
        return $this->clearances->attestationsOf($volunteer);
    }

    /**
     * @phpstan-impure
     */
    public function checkOf(string $volunteer): ?BackgroundCheck
    {
        return $this->clearances->checkOf($volunteer);
    }

    /**
     * @return list<string> the kinds the shift requires that the volunteer lacks, `background-check` among them
     *
     * @phpstan-impure
     */
    public function missing(string $volunteer, Shift $shift): array
    {
        if ([] === $this->requirements->of($shift)) {
            return [];
        }

        return $this->requirements->missing($shift, $this->clearances->attestationsOf($volunteer), $this->clearances->checkOf($volunteer));
    }

    /**
     * @phpstan-impure
     */
    public function mayJoin(string $volunteer, Shift $shift): bool
    {
        return [] === $this->missing($volunteer, $shift);
    }

    /**
     * @throws ShiftRefused with `shift.background_check_required` or `shift.attestation_required`
     */
    public function assertMayJoin(string $volunteer, Shift $shift): void
    {
        if ([] === $this->requirements->of($shift)) {
            return;
        }

        $this->requirements->assertCleared($shift, $this->clearances->attestationsOf($volunteer), $this->clearances->checkOf($volunteer));
    }

    /**
     * Dispatches a notice for each attestation and cleared check that expires within the days of notice and was not
     * noticed yet, then remembers it was.
     *
     * @return list<ExpiryNotice>
     */
    public function notify(): array
    {
        $now = $this->clock->now();
        $horizon = $this->requirements->noticeHorizon($now);
        $notices = $this->requirements->notices(
            $this->clearances->attestationsToNotice($now, $horizon, self::NOTICES),
            $this->clearances->checksToNotice($this->requirements->checksExpiredBy($now), $this->requirements->checksExpiredBy($horizon), self::NOTICES),
            $now,
        );

        foreach ($notices as $notice) {
            $this->events?->dispatch($notice);
            $this->clearances->markNoticed($notice->volunteer, $notice->kind, $now);
        }

        return $notices;
    }

    /**
     * Deletes the attestations and the background checks expired now.
     *
     * @return int how many were deleted
     */
    public function purge(): int
    {
        $now = $this->clock->now();

        return $this->clearances->purge($now, $this->requirements->checksExpiredBy($now));
    }

    /**
     * Deletes the volunteer's attestations and background check.
     */
    public function forget(string $volunteer): void
    {
        $this->clearances->eraseVolunteer($volunteer);
    }
}
