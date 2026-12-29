<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\AccountingExportBundle\Domain\ActivityKind;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\Money\Money;

/**
 * One deposit of the payment processor into the bank, with the activity it settles: the sales and refunds it nets, the
 * fees it kept, the gift cards it sold. What the bank statement shows is the deposit; the entry of the payout explains
 * it, so that the bank reconciliation matches one line to one entry.
 *
 * The day of the deposit is written as it reads in the date's own timezone, never converted: give the day of the bank
 * statement.
 */
final readonly class Payout
{
    public const int MAX_ACTIVITIES = 100_000;

    /**
     * @param list<Activity> $activities
     */
    private function __construct(
        public string $reference,
        public DateTimeImmutable $depositedOn,
        public Money $deposited,
        public array $activities,
    ) {
    }

    /**
     * @param list<Activity> $activities
     */
    public static function of(string $reference, DateTimeImmutable $depositedOn, Money $deposited, array $activities): self
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,64}$/D', $reference)) {
            throw InvalidEntry::because('A payout reference is 1 to 64 visible ASCII characters.');
        }

        if (\count($activities) > self::MAX_ACTIVITIES) {
            throw InvalidEntry::because(\sprintf('A payout settles up to %d activities.', self::MAX_ACTIVITIES));
        }

        foreach ($activities as $activity) {
            if (!$activity->currency()->equals($deposited->currency)) {
                throw InvalidEntry::because(\sprintf('The payout "%s" is in %s: the activity "%s" in %s does not belong to it.', $reference, $deposited->currency, $activity->reference, $activity->currency()));
            }
        }

        return new self($reference, $depositedOn, $deposited, $activities);
    }

    /**
     * What the activity adds up to: sales and gift cards in, refunds and fees out. A deposit that differs is posted as
     * a difference, for someone to look at.
     */
    public function expected(): Money
    {
        $expected = Money::zero($this->deposited->currency);

        foreach ($this->activities as $activity) {
            $expected = match ($activity->kind) {
                ActivityKind::Sale, ActivityKind::GiftCardSold => $expected->add($activity->gross()),
                ActivityKind::Refund, ActivityKind::Fee => $expected->subtract($activity->gross()),
            };
        }

        return $expected;
    }
}
