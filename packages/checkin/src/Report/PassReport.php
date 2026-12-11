<?php

declare(strict_types=1);

namespace Phil\Checkin\Report;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Checkin\CheckIn;
use Phil\Checkin\Credential;
use Phil\Checkin\Exception\InvalidCheckin;
use Phil\Checkin\ScanOutcome;

/**
 * What became of the passes of several days — a weekend, a festival: on which days each one came in, how many came each
 * day, and how many came on one day, two, or every day, so that an organiser sees who used the whole pass and who
 * could have bought a day. A pass came on a day when it was admitted at least once that day in the event's time zone,
 * at any checkpoint; a scan made offline counts as the holder met it at the door.
 */
final readonly class PassReport
{
    /** The most days a report covers: a pass is for an event, not a season. */
    public const int MAX_DAYS = 31;

    /**
     * @param list<string>                $days       `Y-m-d`, in order
     * @param array<string, list<string>> $daysByPass the days each pass came, in order, by its identifier
     */
    private function __construct(
        public array $days,
        public array $daysByPass,
        public int $admissionsOutside,
    ) {
    }

    /**
     * @param list<string>      $passIds  the credentials of the passes, those never scanned included
     * @param list<string>      $days     the days of the passes, `Y-m-d`
     * @param iterable<CheckIn> $checkIns their check-ins, from `Contract\AdmissionHistory::admissionsOf()` or any other
     *                                    source; those of other credentials, refusals and check-outs are left out
     *
     * @throws InvalidCheckin when a pass is not a credential identifier, a day not a date, or the days none or more
     *                        than 31
     */
    public static function of(array $passIds, array $days, DateTimeZone $zone, iterable $checkIns): self
    {
        $days = array_unique($days);
        sort($days);

        if ([] === $days || \count($days) > self::MAX_DAYS) {
            throw InvalidCheckin::because(\sprintf('A report of passes covers 1 to %d days.', self::MAX_DAYS));
        }

        foreach ($days as $day) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);

            if (!$date instanceof DateTimeImmutable || $date->format('Y-m-d') !== $day) {
                throw InvalidCheckin::because('A day of a report of passes is a date, "2026-07-10".');
            }
        }

        $byPass = [];

        foreach ($passIds as $passId) {
            if (1 !== preg_match(Credential::ID_PATTERN, $passId)) {
                throw InvalidCheckin::because(\sprintf('A pass is a credential identifier, 1 to %d printable ASCII characters.', Credential::MAX_ID_LENGTH));
            }

            $byPass[$passId] = [];
        }

        $covered = array_flip($days);
        $outside = 0;

        foreach ($checkIns as $checkIn) {
            if (ScanOutcome::Admitted !== $checkIn->outcome || !isset($byPass[$checkIn->credentialId])) {
                continue;
            }

            $day = $checkIn->scannedAt->setTimezone($zone)->format('Y-m-d');

            if (!isset($covered[$day])) {
                ++$outside;

                continue;
            }

            $byPass[$checkIn->credentialId][$day] = $day;
        }

        foreach ($byPass as $passId => $came) {
            $byPass[$passId] = array_values(array_intersect($days, $came));
        }

        return new self($days, $byPass, $outside);
    }

    /**
     * How many passes came each day, by day.
     *
     * @return array<string, int>
     */
    public function passesByDay(): array
    {
        $counts = array_fill_keys($this->days, 0);

        foreach ($this->daysByPass as $came) {
            foreach ($came as $day) {
                ++$counts[$day];
            }
        }

        return $counts;
    }

    /**
     * How many passes came on no day, on one, on two… up to every day, by that number of days.
     *
     * @return array<int, int>
     */
    public function passesByDaysCome(): array
    {
        $counts = array_fill(0, \count($this->days) + 1, 0);

        foreach ($this->daysByPass as $came) {
            ++$counts[\count($came)];
        }

        return $counts;
    }

    /**
     * The passes that came every day.
     *
     * @return list<string>
     */
    public function everyDay(): array
    {
        return $this->passesThatCame(\count($this->days));
    }

    /**
     * The passes that never came.
     *
     * @return list<string>
     */
    public function never(): array
    {
        return $this->passesThatCame(0);
    }

    /**
     * @return list<string>
     */
    private function passesThatCame(int $days): array
    {
        return array_map(strval(...), array_keys(array_filter($this->daysByPass, static fn (array $came): bool => \count($came) === $days)));
    }
}
