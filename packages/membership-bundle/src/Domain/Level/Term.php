<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Level;

use DateTimeImmutable;
use Phil\MembershipBundle\Domain\Exception\MembershipRefused;

/**
 * The length of a level's periods, and where they end.
 *
 * Fixed periods end on the anchor and every `$months` after it, in the time zone of the start given: a calendar year
 * is `fixed(12)`, an organization's year from 1 September `fixed(12, 9)`. Their months divide a year, so that every
 * year has the same boundaries, and the anchor's day is at most 28, so that it exists in every month.
 */
final readonly class Term
{
    private const array FIXED_MONTHS = [1, 2, 3, 4, 6, 12];

    private function __construct(
        public TermKind $kind,
        public int $months,
        public int $anchorMonth,
        public int $anchorDay,
    ) {
    }

    public static function anniversary(int $months): self
    {
        if ($months < 1 || $months > 120) {
            throw MembershipRefused::invalidTerm('a period lasts 1 to 120 months');
        }

        return new self(TermKind::Anniversary, $months, 1, 1);
    }

    public static function fixed(int $months, int $anchorMonth = 1, int $anchorDay = 1): self
    {
        if (!\in_array($months, self::FIXED_MONTHS, true)) {
            throw MembershipRefused::invalidTerm('a fixed period lasts 1, 2, 3, 4, 6 or 12 months');
        }

        if ($anchorMonth < 1 || $anchorMonth > 12 || $anchorDay < 1 || $anchorDay > 28) {
            throw MembershipRefused::invalidTerm('the anchor of fixed periods is a month and a day from 1 to 28');
        }

        return new self(TermKind::Fixed, $months, $anchorMonth, $anchorDay);
    }

    public static function lifetime(): self
    {
        return new self(TermKind::Lifetime, 0, 1, 1);
    }

    /**
     * The end of the period that starts at `$start`; `null` for a lifetime.
     */
    public function endOf(DateTimeImmutable $start): ?DateTimeImmutable
    {
        return match ($this->kind) {
            TermKind::Lifetime => null,
            TermKind::Anniversary => $this->addMonths($start, $this->months),
            TermKind::Fixed => $this->nextBoundary($start),
        };
    }

    private function nextBoundary(DateTimeImmutable $start): DateTimeImmutable
    {
        // From the anchor a year before the start's: the first boundary after the start is at most a year later.
        $boundary = $start->setDate((int) $start->format('Y'), $this->anchorMonth, $this->anchorDay)->setTime(0, 0)->modify('-1 year');

        do {
            $boundary = $this->addMonths($boundary, $this->months);
        } while ($boundary <= $start);

        return $boundary;
    }

    /**
     * Months added without spilling over: 31 January and a month is 28 or 29 February, never 3 March.
     */
    private function addMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $month = $date->modify(\sprintf('first day of this month +%d months', $months));

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min((int) $date->format('j'), (int) $month->format('t')));
    }
}
