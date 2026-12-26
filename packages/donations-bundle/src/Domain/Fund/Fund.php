<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Fund;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * What donors give to: a cause, a project, the general fund of an organization. It sets the amounts a donor may give
 * in its one currency, the amounts it suggests, whether a donor may give monthly, the tip it offers the platform, and
 * its funding goal, if any.
 */
final readonly class Fund
{
    /** An identifier: a lowercase letter or digit, then up to 63 lowercase letters, digits, `-` or `_`. */
    public const string ID_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}$/D';

    /** The largest amount a gift, a step or a starting amount may be, in minor units: a trillion dollars in cents. */
    public const int MAX_AMOUNT = 100_000_000_000_000;

    /** The most amounts a fund suggests. */
    public const int MAX_SUGGESTED = 8;

    public Currency $currency;

    /** The tip offered to the platform; none unless the fund suggests some. */
    public TipPolicy $tips;

    /**
     * @param list<Money> $suggested the amounts offered as buttons, rising, within the minimum and the maximum
     *
     * @throws DonationRefused when the identifier or the title is refused, the bounds are not 1 ≤ minimum ≤ maximum ≤
     *                         `MAX_AMOUNT` in one currency, the suggestions are more than eight, do not rise or fall
     *                         outside the bounds, or the goal is another fund's or in another currency
     */
    public function __construct(
        public string $id,
        public string $title,
        public Money $minimum,
        public Money $maximum,
        public array $suggested = [],
        public bool $monthly = true,
        ?TipPolicy $tips = null,
        public ?FundingGoal $goal = null,
    ) {
        $this->tips = $tips ?? TipPolicy::none();

        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw DonationRefused::because(\sprintf('A fund identifier is a lowercase letter or digit, then up to 63 lowercase letters, digits, "-" or "_"; "%s" is not.', DonationRefused::excerpt($id)));
        }

        if (1 !== preg_match('/^\S(?:.{0,198}\S)?$/uD', $title)) {
            throw DonationRefused::because(\sprintf('The title of the fund "%s" is 1 to 200 characters, without spaces around.', $id));
        }

        $this->currency = $minimum->currency;

        if (!$maximum->currency->equals($this->currency) || $minimum->minorUnits < 1 || $maximum->isLessThan($minimum) || $maximum->minorUnits > self::MAX_AMOUNT) {
            throw DonationRefused::because(\sprintf('The fund "%s" takes gifts from a minimum of 1 minor unit to a maximum of at most %d, in one currency.', $id, self::MAX_AMOUNT));
        }

        if (\count($suggested) > self::MAX_SUGGESTED) {
            throw DonationRefused::because(\sprintf('The fund "%s" suggests at most %d amounts.', $id, self::MAX_SUGGESTED));
        }

        $previous = null;

        foreach ($suggested as $amount) {
            if (!$this->accepts($amount) || ($previous instanceof Money && !$amount->isGreaterThan($previous))) {
                throw DonationRefused::because(\sprintf('The amounts the fund "%s" suggests rise from its minimum to its maximum, in %s.', $id, $this->currency));
            }

            $previous = $amount;
        }

        if ($goal instanceof FundingGoal && ($goal->milestones->id !== $id || !$goal->starting->currency->equals($this->currency))) {
            throw DonationRefused::because(\sprintf('The goal of the fund "%s" is the goal of "%s" in %s, not its own in %s.', $id, $goal->milestones->id, $goal->starting->currency, $this->currency));
        }
    }

    /**
     * Whether a gift of `$amount` is within the fund's bounds, in its currency.
     */
    public function accepts(Money $amount): bool
    {
        return $amount->currency->equals($this->currency)
            && !$amount->isLessThan($this->minimum)
            && !$amount->isGreaterThan($this->maximum);
    }

    public function allows(Frequency $frequency): bool
    {
        return Frequency::OneTime === $frequency || $this->monthly;
    }
}
