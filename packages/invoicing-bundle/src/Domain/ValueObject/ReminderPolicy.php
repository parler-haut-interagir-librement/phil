<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Model\Invoice;

/**
 * When an overdue invoice is reminded of: once per step, each step a number of days past the due date. With the default
 * steps, 1, 7 and 30, an invoice due on the 1st is reminded of on the 2nd, the 8th and the 31st, and never after; a run
 * that missed a day catches up with one reminder, not with every step it missed.
 */
final readonly class ReminderPolicy
{
    public const array DEFAULT_DAYS = [1, 7, 30];

    /**
     * @param list<int> $days
     */
    private function __construct(
        public array $days,
    ) {
    }

    /**
     * @param list<int> $days the days past the due date, each above the one before, from 1 to 365
     */
    public static function of(array $days = self::DEFAULT_DAYS): self
    {
        $previous = 0;

        foreach ($days as $day) {
            if ($day <= $previous || $day > PaymentTerms::MAX_DAYS) {
                throw InvalidInvoice::because('The reminder days are 1 to 365, each above the one before.');
            }

            $previous = $day;
        }

        return new self($days);
    }

    /**
     * The step of the reminder an invoice is due on a day, from 1, or `null` when none is.
     *
     * @return positive-int|null
     */
    public function stepDue(Invoice $invoice, DateTimeImmutable $on): ?int
    {
        $sent = $invoice->reminders();
        $step = \count($sent);

        if (!isset($this->days[$step]) || $invoice->daysOverdue($on) < $this->days[$step]) {
            return null;
        }

        $last = array_last($sent);

        return null !== $last && Day::between($last, $on) < 1 ? null : $step + 1;
    }
}
