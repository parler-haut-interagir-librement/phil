<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Form;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidDay;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\Reservation\Exception\InvalidInterval;
use Phil\Reservation\Interval;

/**
 * What the form of an absence holds. Days are `Y-m-d` and times `H:i`, on the clock of the resource; without a time, the
 * absence starts with its first day, or ends with its last. A field of a form left empty gives an empty text.
 */
final class AbsenceInput
{
    public ?string $resource = null;

    public ?string $firstDay = null;

    public ?string $startTime = null {
        set => '' === $value ? null : $value;
    }

    public ?string $lastDay = null;

    public ?string $endTime = null {
        set => '' === $value ? null : $value;
    }

    public AbsenceReason $reason = AbsenceReason::Unspecified;

    public bool $showsReason = false;

    public ?string $publicNote = null;

    public ?string $privateNote = null;

    public ?string $forwardTo = null;

    /** The version read before the change. */
    public ?string $version = null;

    public static function of(StoredAbsence $absence): self
    {
        $input = new self();
        $input->resource = $absence->resource()->id;
        [$input->firstDay, $input->startTime, $input->lastDay, $input->endTime] = self::clock($absence->interval(), $absence->resource()->timezone());
        $input->reason = $absence->reason();
        $input->showsReason = $absence->showsReason();
        $input->publicNote = $absence->publicNote();
        $input->privateNote = $absence->privateNote();
        $input->forwardTo = $absence->forwardTo()?->id;
        $input->version = (string) $absence->version();

        return $input;
    }

    /**
     * @param ?StoredAbsence $kept       the absence before its change
     * @param bool           $seesReason whether the form showed its reason: otherwise it stays as it was
     *
     * @throws InvalidDay      when the last day comes before the first
     * @throws InvalidInterval when it ends before it starts
     */
    public function draft(DateTimeZone $zone, ?StoredAbsence $kept = null, bool $seesReason = true): AbsenceDraft
    {
        $hidden = $seesReason ? null : $kept;
        // Given to another resource, a hidden reason would be read by the person that one is.
        $moved = $hidden instanceof StoredAbsence && $hidden->resource()->id !== $this->resource;

        return new AbsenceDraft(
            $this->resource ?? '',
            $this->interval($zone, $kept),
            $moved ? AbsenceReason::Unspecified : $hidden?->reason() ?? $this->reason,
            $hidden?->showsReason() ?? $this->showsReason,
            self::text($this->publicNote),
            self::text($this->privateNote),
            $this->forwardTo,
        );
    }

    /**
     * A note with the line breaks of a text rather than those of a form, or null when it is blank.
     */
    public static function text(?string $note): ?string
    {
        $note = trim(str_replace("\r\n", "\n", $note ?? ''));

        return '' === $note ? null : $note;
    }

    private function interval(DateTimeZone $zone, ?StoredAbsence $kept): Interval
    {
        $first = $this->firstDay ?? '';
        $last = $this->lastDay ?? '';

        // Unchanged, the moments stay the same: a time the clock shows twice does not say which of the two it is.
        if ($kept instanceof StoredAbsence && $kept->resource()->id === $this->resource && [$first, $this->startTime, $last, $this->endTime] === self::clock($kept->interval(), $zone)) {
            return $kept->interval();
        }

        $days = CalendarDays::interval($first, $last, $zone);

        return new Interval(
            $this->at($first, $this->startTime, $zone) ?? $days->start,
            $this->at($last, $this->endTime, $zone) ?? $days->end,
        );
    }

    /**
     * @return array{string, ?string, string, ?string} the first day, its time, the last day, its time
     */
    private static function clock(Interval $interval, DateTimeZone $zone): array
    {
        $start = $interval->start->setTimezone($zone);
        $end = $interval->end->setTimezone($zone);
        $first = $start->format('Y-m-d');
        $last = $end->format('Y-m-d');
        $whole = CalendarDays::midnight($last, $zone)->getTimestamp() === $interval->until;

        return [
            $first,
            CalendarDays::midnight($first, $zone)->getTimestamp() === $interval->from ? null : $start->format('H:i'),
            $whole ? CalendarDays::shift($last, -1) : $last,
            $whole ? null : $end->format('H:i'),
        ];
    }

    private function at(string $day, ?string $time, DateTimeZone $zone): ?DateTimeImmutable
    {
        if (null === $time) {
            return null;
        }

        [$hour, $minute] = array_map(intval(...), explode(':', $time));

        return CalendarDays::midnight($day, $zone)->setTime($hour, $minute);
    }
}
