<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain;

use DateTimeImmutable;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\Money\Money;

/**
 * The terms a shop offers to pay an order in instalments: how many, how far apart, from what order total, by what
 * deadline, and how long a declined instalment may be fixed. A plan copies what it needs of them when it opens, so a
 * change to the terms only reaches the orders placed after it.
 *
 * The first instalment is paid at checkout; the others fall due one interval apart, counted from the opening. A month
 * counted from the 31st falls on the last day of a shorter month, without drifting from then on.
 */
final readonly class PlanTerms
{
    public const int MIN_INSTALMENTS = 2;

    public const int MAX_INSTALMENTS = 24;

    public const int MAX_GRACE_DAYS = 60;

    /** The farthest the last instalment falls after the first, in days counted at the longest of each unit. */
    public const int MAX_SPAN_DAYS = 3_650;

    /** The longest day count of each unit of the interval, to hold a plan within `MAX_SPAN_DAYS`. */
    private const array LONGEST_DAYS = ['D' => 1, 'W' => 7, 'M' => 31, 'Y' => 366];

    public int $every;

    /** @var 'D'|'W'|'M'|'Y' */
    public string $unit;

    /**
     * @param string                 $interval the time between two instalments, one ISO 8601 unit of days, weeks, months or years: "P1M", "P2W"
     * @param Money                  $minimum  the smallest order total offered the plan, taxes and shipping included
     * @param DateTimeImmutable|null $deadline the latest any instalment may fall: fewer instalments are offered as it nears
     *
     * @throws PaymentPlanRefused
     */
    public function __construct(
        public string $name,
        public int $instalments,
        public string $interval,
        public Money $minimum,
        public ?DateTimeImmutable $deadline = null,
        public int $graceDays = 7,
    ) {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $name)) {
            throw PaymentPlanRefused::because(\sprintf('"%s" is not the name of payment plan terms: lowercase letters, digits, "_" and "-", 64 at most.', PaymentPlanRefused::excerpt($name)));
        }

        if ($instalments < self::MIN_INSTALMENTS || $instalments > self::MAX_INSTALMENTS) {
            throw PaymentPlanRefused::because(\sprintf('A plan has %d to %d instalments, not %d.', self::MIN_INSTALMENTS, self::MAX_INSTALMENTS, $instalments));
        }

        if (1 !== preg_match('/^P([1-9]\d{0,3})([DWMY])$/D', $interval, $parts)) {
            throw PaymentPlanRefused::because(\sprintf('"%s" is not an interval of days, weeks, months or years such as "P1M".', PaymentPlanRefused::excerpt($interval)));
        }

        $this->every = (int) $parts[1];
        /** @var 'D'|'W'|'M'|'Y' $unit */
        $unit = $parts[2];
        $this->unit = $unit;

        if ($this->every * self::LONGEST_DAYS[$unit] * ($instalments - 1) > self::MAX_SPAN_DAYS) {
            throw PaymentPlanRefused::because(\sprintf('The instalments of "%s" span more than %d days.', $name, self::MAX_SPAN_DAYS));
        }

        if ($minimum->isNegative()) {
            throw PaymentPlanRefused::because(\sprintf('The minimum of "%s" is not a negative amount.', $name));
        }

        if ($graceDays < 0 || $graceDays > self::MAX_GRACE_DAYS) {
            throw PaymentPlanRefused::because(\sprintf('A declined instalment is fixed within 0 to %d days, not %d.', self::MAX_GRACE_DAYS, $graceDays));
        }
    }

    /**
     * How many instalments an order opened at `$at` gets: the terms' number, fewer when the deadline comes first.
     */
    public function instalmentsAt(DateTimeImmutable $at): int
    {
        $count = 0;

        while ($count < $this->instalments && (!$this->deadline instanceof DateTimeImmutable || $this->dueAt($at, $count) <= $this->deadline)) {
            ++$count;
        }

        return $count;
    }

    /**
     * Whether an order of this total, opened at `$at`, may be paid under these terms: in their currency, at least their
     * minimum, with two instalments or more before the deadline, none of them zero.
     */
    public function offers(Money $total, DateTimeImmutable $at): bool
    {
        return $total->currency->code === $this->minimum->currency->code
            && $total->compare($this->minimum) >= 0
            && $this->instalmentsAt($at) >= self::MIN_INSTALMENTS
            && $total->minorUnits >= $this->instalmentsAt($at);
    }

    /**
     * The instalments of a total opened at `$at`. The total is split evenly; the cents left over go to the first
     * instalments, so that the same total always gives the same schedule.
     *
     * @return non-empty-list<Instalment>
     *
     * @throws PaymentPlanRefused when the terms do not offer a plan for this total at this moment
     */
    public function schedule(Money $total, DateTimeImmutable $at): array
    {
        if (!$this->offers($total, $at)) {
            throw PaymentPlanRefused::because(\sprintf('The terms "%s" do not offer a plan for %s %s on %s.', $this->name, $total->toDecimal(), $total->currency->code, $at->format('Y-m-d')));
        }

        // Two parts or more: the terms offer the plan.
        /** @var non-empty-list<Instalment> $instalments */
        $instalments = [];

        foreach ($total->split($this->instalmentsAt($at)) as $index => $amount) {
            $instalments[] = new Instalment($index + 1, $amount, $this->dueAt($at, $index));
        }

        return $instalments;
    }

    /**
     * When the instalment after `$intervals` intervals falls, counted from the opening rather than from the previous
     * instalment so that a short month does not pull every later one back.
     */
    private function dueAt(DateTimeImmutable $start, int $intervals): DateTimeImmutable
    {
        $steps = $intervals * $this->every;

        if ('D' === $this->unit || 'W' === $this->unit) {
            return $start->modify(\sprintf('+%d days', 'W' === $this->unit ? 7 * $steps : $steps));
        }

        $months = 'Y' === $this->unit ? 12 * $steps : $steps;
        $month = $start->modify('first day of this month')->modify(\sprintf('+%d months', $months));

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min((int) $start->format('j'), (int) $month->format('t')));
    }
}
