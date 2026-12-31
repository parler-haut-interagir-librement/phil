<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use DateTimeImmutable;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\Money\Money;

/**
 * What a piece brought back late costs: an amount for each period started since the end of the rental, once the grace
 * is over, up to a maximum per piece. The grace only forgives: past it, the periods count from the end of the rental.
 */
final readonly class LateFee
{
    /** The longest period and the longest grace: 30 days, in minutes. */
    public const int MAX_MINUTES = 43_200;

    /**
     * @param Money  $amount       for one piece and one period
     * @param int    $everyMinutes the length of a period: a day by default
     * @param ?Money $maximum      the most one piece costs, however late
     *
     * @throws InvalidRental when an amount is not positive, the currencies differ or a length is out of bounds
     */
    public function __construct(
        public Money $amount,
        public int $everyMinutes = 1440,
        public int $graceMinutes = 0,
        public ?Money $maximum = null,
    ) {
        if (!$amount->isPositive() || ($maximum instanceof Money && !$maximum->isPositive())) {
            throw InvalidRental::because('A late fee and its maximum are above zero.');
        }

        if ($maximum instanceof Money && !$maximum->currency->equals($amount->currency)) {
            throw InvalidRental::because('A late fee and its maximum are in the same currency.');
        }

        if ($everyMinutes < 1 || $everyMinutes > self::MAX_MINUTES || $graceMinutes < 0 || $graceMinutes > self::MAX_MINUTES) {
            throw InvalidRental::because(\sprintf('The period of a late fee lasts from 1 to %1$d minutes, its grace from 0 to %1$d.', self::MAX_MINUTES));
        }
    }

    /**
     * What some pieces brought back at a moment cost, zero when they are on time.
     */
    public function due(DateTimeImmutable $end, DateTimeImmutable $back, int $quantity): Money
    {
        $late = $back->getTimestamp() - $end->getTimestamp();

        if ($late <= $this->graceMinutes * 60) {
            return Money::zero($this->amount->currency);
        }

        $period = $this->everyMinutes * 60;
        $fee = $this->amount->multiply(intdiv($late + $period - 1, $period));

        if ($this->maximum instanceof Money && $fee->isGreaterThan($this->maximum)) {
            $fee = $this->maximum;
        }

        return $fee->multiply($quantity);
    }
}
