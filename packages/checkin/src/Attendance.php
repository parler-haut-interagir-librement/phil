<?php

declare(strict_types=1);

namespace Phil\Checkin;

use DateTimeImmutable;
use Phil\Checkin\Exception\InvalidCheckin;

/**
 * Where a credential stands: how many times it let its holder in, whether they are inside, and when they last came
 * in. Its version counts the check-ins that changed it, admissions and check-outs: a store records the next one only
 * if the version it was decided on is still the last, so that two devices never both admit the last entry.
 *
 * `inside` follows the order the check-ins were recorded. A journal synchronised late breaks it: the exit of a holder
 * who has since come back is recorded after their return. `toVerify` says that the last check-in was made offline and
 * that the instants of the scans contradict it, or that a holder inside was refused their exit since they came in, and
 * may have left. Neither is settled here, a device's clock may be wrong: a list kept for the safety of the people on a
 * site holds whoever is `inside` or `toVerify`.
 */
final readonly class Attendance
{
    public bool $toVerify;

    private function __construct(
        public int $version,
        public int $entries,
        public bool $inside,
        public ?DateTimeImmutable $lastEntryAt,
        public ?DateTimeImmutable $lastExitAt,
        public ?DateTimeImmutable $turnedAwayAt,
        public bool $lastOffline,
        public ?DateTimeImmutable $exitRefusedAt,
    ) {
        $entry = $lastEntryAt?->getTimestamp();
        $exit = $lastExitAt?->getTimestamp();
        $exitRefused = $exitRefusedAt?->getTimestamp();
        $this->toVerify = ($inside && null !== $exitRefused && $exitRefused >= $entry)
            || ($lastOffline && null !== $exit && ($inside ? $exit >= $entry : max($entry, $turnedAwayAt?->getTimestamp()) >= $exit));
    }

    /**
     * A credential never scanned in.
     */
    public static function none(): self
    {
        return new self(0, 0, false, null, null, null, false, null);
    }

    /**
     * The attendance a store kept. A store that leaves out the last four never has an attendance to verify.
     *
     * @param ?DateTimeImmutable $lastEntryAt   the latest instant of its admissions, whatever the order recorded
     * @param ?DateTimeImmutable $lastExitAt    the latest instant of its check-outs, whatever the order recorded
     * @param ?DateTimeImmutable $turnedAwayAt  the latest instant of its entries refused as `AlreadyAdmitted` before the
     *                                          last check-in was recorded, or with `Admitted` as their conflict
     * @param bool               $lastOffline   whether the last check-in recorded, by sequence, was made offline
     * @param ?DateTimeImmutable $exitRefusedAt the latest instant of its exits refused as `Revoked` or `WrongCheckpoint`
     *
     * @throws InvalidCheckin when the counts cannot go together
     */
    public static function restore(
        int $version,
        int $entries,
        bool $inside,
        ?DateTimeImmutable $lastEntryAt,
        ?DateTimeImmutable $lastExitAt = null,
        ?DateTimeImmutable $turnedAwayAt = null,
        bool $lastOffline = false,
        ?DateTimeImmutable $exitRefusedAt = null,
    ): self {
        if ($entries < 0 || $entries > $version || ($entries > 0) !== ($lastEntryAt instanceof DateTimeImmutable) || ($inside && 0 === $entries)) {
            throw InvalidCheckin::because('An attendance counts its entries among its check-ins, has a last entry once it has one, and is inside only after an entry.');
        }

        if ($lastExitAt instanceof DateTimeImmutable && $entries === $version) {
            throw InvalidCheckin::because('An attendance has a last exit only once a check-out is among its check-ins.');
        }

        return new self($version, $entries, $inside, $lastEntryAt, $lastExitAt, $turnedAwayAt, $lastOffline, $exitRefusedAt);
    }

    /**
     * The attendance once a check-in decided on this one is recorded. A refusal changes neither its version, its
     * entries nor whether the holder is inside; an entry refused because the ledger had the holder inside is kept as
     * `turnedAwayAt`, for an exit that reaches the ledger after it, and an exit refused because the credential is
     * revoked or does not open the checkpoint is kept as `exitRefusedAt`.
     */
    public function after(CheckIn $checkIn): self
    {
        return match ($checkIn->outcome) {
            ScanOutcome::Admitted => new self($this->version + 1, $this->entries + 1, true, $this->later($this->lastEntryAt, $checkIn->scannedAt), $this->lastExitAt, $this->turnedAwayAt, $checkIn->offline, $this->exitRefusedAt),
            ScanOutcome::CheckedOut => new self($this->version + 1, $this->entries, false, $this->lastEntryAt, $this->later($this->lastExitAt, $checkIn->scannedAt), $this->turnedAwayAt, $checkIn->offline, $this->exitRefusedAt),
            ScanOutcome::AlreadyAdmitted => $this->inside || ScanOutcome::Admitted === $checkIn->conflict
                ? new self($this->version, $this->entries, $this->inside, $this->lastEntryAt, $this->lastExitAt, $this->later($this->turnedAwayAt, $checkIn->scannedAt), $this->lastOffline, $this->exitRefusedAt)
                : $this,
            ScanOutcome::Revoked, ScanOutcome::WrongCheckpoint => Direction::Out === $checkIn->direction
                ? new self($this->version, $this->entries, $this->inside, $this->lastEntryAt, $this->lastExitAt, $this->turnedAwayAt, $this->lastOffline, $this->later($this->exitRefusedAt, $checkIn->scannedAt))
                : $this,
            default => $this,
        };
    }

    private function later(?DateTimeImmutable $known, DateTimeImmutable $at): DateTimeImmutable
    {
        return max($known ?? $at, $at);
    }
}
