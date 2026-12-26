<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Fund;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\Money\Money;

/**
 * The tip a donor may add for the platform that collects for the fund: never preselected, the choices always starting
 * at zero, so that giving nothing more is as visible as giving more. A fund that offers none suggests nothing.
 */
final readonly class TipPolicy
{
    /** The highest percentage a suggestion may be. */
    public const int MAX_PERCENT = 30;

    /** The most suggestions besides zero. */
    public const int MAX_SUGGESTIONS = 5;

    /**
     * @param list<int> $percents the percentages of the donation suggested, each from 1 to 30, from the lowest
     */
    private function __construct(public array $percents)
    {
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @param list<int> $percents the percentages of the donation suggested, each from 1 to 30, from the lowest
     *
     * @throws DonationRefused when there is none, more than five, one outside 1 to 30, or they do not rise
     */
    public static function suggesting(array $percents): self
    {
        if ([] === $percents || \count($percents) > self::MAX_SUGGESTIONS) {
            throw DonationRefused::because(\sprintf('A tip offered suggests from 1 to %d percentages; %d is not that.', self::MAX_SUGGESTIONS, \count($percents)));
        }

        $previous = 0;

        foreach ($percents as $percent) {
            if ($percent <= $previous || $percent > self::MAX_PERCENT) {
                throw DonationRefused::because(\sprintf('The percentages of a tip rise from 1 to %d; %s do not.', self::MAX_PERCENT, implode(', ', $percents)));
            }

            $previous = $percent;
        }

        return new self($percents);
    }

    public function isOffered(): bool
    {
        return [] !== $this->percents;
    }

    /**
     * The tips to offer beside a donation: zero first, then each percentage of it, rounded half up to the minor unit,
     * a tip equal to the one before left out. Nothing when the fund offers no tip.
     *
     * @return list<Money>
     */
    public function suggestionsFor(Money $donation): array
    {
        if (!$this->isOffered()) {
            return [];
        }

        $tips = [Money::zero($donation->currency)];

        foreach ($this->percents as $percent) {
            // Amounts stay below Fund::MAX_AMOUNT, so the product fits an integer.
            $tip = Money::of(intdiv($donation->minorUnits * $percent + 50, 100), $donation->currency);

            if (!$tip->equals($tips[\count($tips) - 1])) {
                $tips[] = $tip;
            }
        }

        return $tips;
    }
}
