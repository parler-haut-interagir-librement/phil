<?php

declare(strict_types=1);

namespace Phil\LegalNotices;

use DateInterval;
use DateTimeImmutable;
use Phil\LegalNotices\Exception\InvalidLegalNotice;

/**
 * The rotation of a site's backups, as the privacy policy states how long a backup keeps what it copied: the most
 * recent `last` backups, and the most recent one of each of the latest `daily` days, `weekly` weeks and `monthly`
 * months, taken every `interval`.
 *
 * A rule keeps `n` backups at most `n` periods apart, a period being its own or the interval when backups are rarer:
 * seven daily backups taken weekly span seven weeks. The longest of the rules is the period the policy states, an upper
 * bound rather than an average, so that it never says less than what is kept. A rotation that keeps nothing by any rule
 * removes no backup: the policy says they are kept with no set end.
 */
final readonly class BackupRotation
{
    private const array PERIODS = ['daily' => 'P1D', 'weekly' => 'P1W', 'monthly' => 'P1M'];

    /** Durations are compared from one fixed day, so that the same rotation always states the same period. */
    private const string REFERENCE_DAY = '2001-01-01T00:00:00+00:00';

    /**
     * @throws InvalidLegalNotice
     */
    public function __construct(
        public int $last = 0,
        public int $daily = 0,
        public int $weekly = 0,
        public int $monthly = 0,
        public string $interval = 'P1D',
    ) {
        if (min($last, $daily, $weekly, $monthly) < 0) {
            throw InvalidLegalNotice::because('backup_rotation', 'A rotation keeps zero or more backups by each rule.');
        }

        DurationWords::parts($interval);
    }

    /**
     * The longest a backup is kept, as an ISO 8601 duration, or null when the rotation removes none.
     *
     * @throws InvalidLegalNotice when a span is too long to be written with four digits per part
     */
    public function longest(): ?string
    {
        $longest = null;
        $longestEnd = null;

        foreach ([[$this->last, $this->interval], ...$this->periodRules()] as [$count, $period]) {
            if (0 === $count) {
                continue;
            }

            $span = $this->times($this->later($period, $this->interval), $count);
            $end = $this->end($span);

            if (null === $longestEnd || $end > $longestEnd) {
                [$longest, $longestEnd] = [$span, $end];
            }
        }

        return $longest;
    }

    /**
     * The retention the privacy policy lists for the backups.
     *
     * @param array<array-key, mixed> $labels what is kept, by locale
     *
     * @throws InvalidLegalNotice
     */
    public function retention(string $id, string $label, array $labels = []): RetentionDuration
    {
        $longest = $this->longest();

        return null === $longest
            ? new RetentionDuration($id, $label, RetentionKind::Indefinite, labels: $labels)
            : new RetentionDuration($id, $label, RetentionKind::Fixed, $longest, labels: $labels);
    }

    /**
     * @return list<array{int, string}>
     */
    private function periodRules(): array
    {
        return [[$this->daily, self::PERIODS['daily']], [$this->weekly, self::PERIODS['weekly']], [$this->monthly, self::PERIODS['monthly']]];
    }

    private function later(string $period, string $interval): string
    {
        return $this->end($interval) > $this->end($period) ? $interval : $period;
    }

    private function end(string $duration): int
    {
        return new DateTimeImmutable(self::REFERENCE_DAY)->add(new DateInterval($duration))->getTimestamp();
    }

    /**
     * A duration repeated: each of its parts multiplied.
     *
     * @throws InvalidLegalNotice
     */
    private function times(string $duration, int $count): string
    {
        $parts = DurationWords::parts($duration);
        $date = '';
        $time = '';

        foreach (['Y', 'M', 'W', 'D', 'H', 'M', 'S'] as $index => $unit) {
            if (isset($parts[$index])) {
                $part = ($parts[$index] * $count).$unit;

                if ($index < 4) {
                    $date .= $part;
                } else {
                    $time .= $part;
                }
            }
        }

        $span = 'P'.$date.('' === $time ? '' : 'T'.$time);
        DurationWords::parts($span);

        return $span;
    }
}
