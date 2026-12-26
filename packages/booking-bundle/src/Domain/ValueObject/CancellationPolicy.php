<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\Money\Money;
use Phil\Reservation\Interval;

/**
 * What an appointment type declares, shows and applies when an appointment is cancelled, moved or missed: the notice,
 * the fee of a cancellation that comes later than it, the fee of a no-show, and whether a booked appointment may be
 * moved. No fee is ever charged that the policy does not declare.
 */
final readonly class CancellationPolicy
{
    /**
     * @param int $noticeMinutes how long before the start a cancellation or a move is still on time
     *
     * @throws InvalidDefinition when the notice is negative or a fee is not above zero
     */
    public function __construct(
        public int $noticeMinutes = 0,
        public ?Money $lateCancellationFee = null,
        public ?Money $noShowFee = null,
        public bool $reschedulable = true,
    ) {
        if ($noticeMinutes < 0) {
            throw InvalidDefinition::because(\sprintf('A notice is zero minutes or more, not %d.', $noticeMinutes));
        }

        foreach ([$lateCancellationFee, $noShowFee] as $fee) {
            if ($fee instanceof Money && !$fee->isPositive()) {
                throw InvalidDefinition::because(\sprintf('A fee is above zero, not %s.', $fee->toDecimal()));
            }
        }
    }

    /**
     * Whether a cancellation or a move at a moment comes after the notice. On the notice's last second it is on time.
     */
    public function isLate(Interval $appointment, DateTimeImmutable $now): bool
    {
        return $now->getTimestamp() > $appointment->from - $this->noticeMinutes * 60;
    }

    /**
     * The fee of a cancellation at a moment, or nothing when it is on time or the policy declares none.
     */
    public function cancellationFee(Interval $appointment, DateTimeImmutable $now): ?Money
    {
        return $this->isLate($appointment, $now) ? $this->lateCancellationFee : null;
    }
}
