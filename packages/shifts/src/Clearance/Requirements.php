<?php

declare(strict_types=1);

namespace Phil\Shifts\Clearance;

use DateTimeImmutable;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Exception\ShiftRefused;
use Phil\Shifts\Shift\Identifier;
use Phil\Shifts\Shift\Shift;

/**
 * What the role a shift requires asks of its volunteers: attestations of some kinds, valid for the whole shift, and,
 * for a role that works with minors, a background check cleared and recent enough. A shift that requires no role, or a
 * role listed nowhere, asks nothing.
 *
 * A background check holds 1 to 120 months, 36 by default; a notice goes out 1 to 365 days before an attestation or a
 * check expires, 30 by default. Every check takes the months of the requirements, so a stricter policy applies at once
 * to the checks already recorded.
 */
final readonly class Requirements
{
    public const string BACKGROUND_CHECK = 'background-check';

    public const int CHECK_MONTHS = 36;

    public const int MAX_CHECK_MONTHS = 120;

    public const int NOTICE_DAYS = 30;

    public const int MAX_NOTICE_DAYS = 365;

    /**
     * @param array<array-key, list<string>> $attestations    the kinds of attestation each role requires, a numeric role
     *                                                        being an integer key in PHP
     * @param list<string>                   $rolesWithMinors the roles whose volunteers work with minors
     *
     * @throws InvalidShift when a role or a kind is not an identifier, or a duration is outside its bounds
     */
    public function __construct(
        public array $attestations = [],
        public array $rolesWithMinors = [],
        public int $checkMonths = self::CHECK_MONTHS,
        public int $noticeDays = self::NOTICE_DAYS,
    ) {
        foreach ($attestations as $role => $kinds) {
            Identifier::role((string) $role);

            foreach ($kinds as $kind) {
                self::kind($kind);
            }
        }

        foreach ($rolesWithMinors as $role) {
            Identifier::role($role);
        }

        if ($checkMonths < 1 || $checkMonths > self::MAX_CHECK_MONTHS) {
            throw InvalidShift::because('A background check holds 1 to 120 months.');
        }

        if ($noticeDays < 1 || $noticeDays > self::MAX_NOTICE_DAYS) {
            throw InvalidShift::because('A notice goes out 1 to 365 days before an expiry.');
        }
    }

    /**
     * The rules of a kind of attestation: those of an identifier of a shift, except `background-check`, which a check
     * stands for.
     *
     * @throws InvalidShift when the kind is not one
     */
    public static function kind(string $kind): string
    {
        Identifier::key($kind, 'kind of attestation');

        if (self::BACKGROUND_CHECK === $kind) {
            throw InvalidShift::because('The kind "background-check" is the one of a background check, not of an attestation.');
        }

        return $kind;
    }

    /**
     * @return list<string> the kinds of attestation the shift requires, `background-check` last when its role works
     *                      with minors
     */
    public function of(Shift $shift): array
    {
        $role = $shift->requiredRole;

        if (null === $role) {
            return [];
        }

        $kinds = array_values(array_unique($this->attestations[$role] ?? []));

        if (\in_array($role, $this->rolesWithMinors, true)) {
            $kinds[] = self::BACKGROUND_CHECK;
        }

        return $kinds;
    }

    /**
     * @param list<Attestation> $attestations the volunteer's
     *
     * @return list<string> the kinds the shift requires that the volunteer lacks for its whole window
     */
    public function missing(Shift $shift, array $attestations, ?BackgroundCheck $check): array
    {
        $missing = [];

        foreach ($this->of($shift) as $kind) {
            if (self::BACKGROUND_CHECK === $kind ? !$this->clears($check, $shift) : !$this->holds($attestations, $kind, $shift)) {
                $missing[] = $kind;
            }
        }

        return $missing;
    }

    /**
     * @param list<Attestation> $attestations the volunteer's
     *
     * @throws ShiftRefused with `shift.background_check_required` when the background check is missing, not cleared or
     *                      too old by the end of the shift, else `shift.attestation_required` when an attestation is
     *                      missing or expires before the end of the shift
     */
    public function assertCleared(Shift $shift, array $attestations, ?BackgroundCheck $check): void
    {
        $missing = $this->missing($shift, $attestations, $check);

        if (\in_array(self::BACKGROUND_CHECK, $missing, true)) {
            throw ShiftRefused::because(ShiftRefused::BACKGROUND_CHECK_REQUIRED);
        }

        if ([] !== $missing) {
            throw ShiftRefused::because(ShiftRefused::ATTESTATION_REQUIRED);
        }
    }

    /**
     * The instant a check stops holding: its date and the months of the requirements.
     */
    public function expiryOf(BackgroundCheck $check): DateTimeImmutable
    {
        return $check->checkedAt->modify(\sprintf('+%d months', $this->checkMonths));
    }

    /**
     * The checks made at this instant or before have expired at `$now`; the store purges them.
     */
    public function checksExpiredBy(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d months', $this->checkMonths));
    }

    /**
     * The instant until which an expiry is worth a notice at `$now`.
     */
    public function noticeHorizon(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify(\sprintf('+%d days', $this->noticeDays));
    }

    /**
     * @param list<Attestation>     $attestations
     * @param list<BackgroundCheck> $checks
     *
     * @return list<ExpiryNotice> the attestations and the cleared checks still valid at `$now` that expire within
     *                            the days of notice, the attestations first
     */
    public function notices(array $attestations, array $checks, DateTimeImmutable $now): array
    {
        $horizon = $this->noticeHorizon($now);
        $notices = [];

        foreach ($attestations as $attestation) {
            if ($attestation->expiresAt > $now && $attestation->expiresAt <= $horizon) {
                $notices[] = new ExpiryNotice($attestation->volunteer, $attestation->kind, $attestation->expiresAt);
            }
        }

        foreach ($checks as $check) {
            $expiry = $this->expiryOf($check);

            if ($check->isCleared() && $expiry > $now && $expiry <= $horizon) {
                $notices[] = new ExpiryNotice($check->volunteer, self::BACKGROUND_CHECK, $expiry);
            }
        }

        return $notices;
    }

    /**
     * @param list<Attestation> $attestations
     */
    private function holds(array $attestations, string $kind, Shift $shift): bool
    {
        return array_any($attestations, static fn (Attestation $attestation): bool => $attestation->kind === $kind && $attestation->covers($shift));
    }

    private function clears(?BackgroundCheck $check, Shift $shift): bool
    {
        return $check instanceof BackgroundCheck
            && $check->isCleared()
            && $check->checkedAt <= $shift->startsAt
            && $this->expiryOf($check) >= $shift->endsAt;
    }
}
