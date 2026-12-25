<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application;

use InvalidArgumentException;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * The ceiling of what a ride costs: its kilometres at a rate, shared among everyone in the car, the driver included. It
 * counts every seat as taken, so that a full car never receives more than that ceiling less the share of its driver.
 *
 * The amounts are indicative: the bundle takes no payment.
 */
final readonly class CostSharing
{
    /** The highest rate, in the smallest unit of the currency: the longest ride at that rate fits a 32-bit column. */
    private const int MAX_RATE = 100_000;

    public Currency $currency;

    /** What a kilometre costs; zero when rides are free. */
    public Money $rate;

    /**
     * @param string $currency an ISO 4217 code
     * @param string $rate     what a kilometre costs, a decimal of that currency such as `0.54`; `0` for free rides only
     *
     * @throws InvalidArgumentException when the currency or the rate is not one
     */
    public function __construct(string $currency, string $rate)
    {
        try {
            $this->currency = Currency::of($currency);
            $this->rate = Money::ofDecimal($rate, $this->currency);
        } catch (MoneyException $moneyException) {
            throw new InvalidArgumentException(\sprintf('The rate per kilometre of phil_carpool, "%s %s", is not an amount.', $rate, $currency), previous: $moneyException);
        }

        if ($this->rate->isNegative() || $this->rate->minorUnits > self::MAX_RATE) {
            throw new InvalidArgumentException(\sprintf('The rate per kilometre of phil_carpool is from 0 to %d of the smallest unit of its currency.', self::MAX_RATE));
        }
    }

    public function isOn(): bool
    {
        return $this->rate->isPositive();
    }

    /**
     * What a ride costs at most, for the whole car.
     */
    public function ceiling(int $kilometers): Money
    {
        return $this->rate->multiply($kilometers);
    }

    /**
     * The most each seat is asked for, all of them taken and the driver keeping a share as large, rounded down.
     */
    public function ceilingPerSeat(int $kilometers, int $seats): Money
    {
        return Money::of(intdiv($this->ceiling($kilometers)->minorUnits, max(1, $seats) + 1), $this->currency);
    }

    /**
     * @throws InputRefused when the ride asks for more than it costs, or for another currency
     */
    public function check(RideOffer $offer): void
    {
        if ($offer->contribution->isZero()) {
            return;
        }

        if (!$this->isOn()) {
            throw InputRefused::because(Refusal::NoCostSharing);
        }

        if (!$offer->contribution->currency->equals($this->currency)) {
            throw InputRefused::because(Refusal::Amount);
        }

        $ceiling = $this->ceilingPerSeat($offer->kilometers, $offer->seats);

        if ($offer->contribution->isGreaterThan($ceiling)) {
            throw InputRefused::because(Refusal::TooMuch, ['%ceiling%' => $ceiling->toDecimal(), '%currency%' => $this->currency->code, '%kilometers%' => $offer->kilometers, '%seats%' => $offer->seats]);
        }
    }
}
