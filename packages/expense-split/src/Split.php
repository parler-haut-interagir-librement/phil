<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Internal\Rules;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * Who shares an expense, and in which proportions. Every method comes down to whole weights given to
 * `Money::allocate()`, so the shares always add up to the expense, to the unit: the units left over go to the shares
 * rounded down the most, the earliest participant first on a tie.
 */
final readonly class Split
{
    public const int MAX_PARTICIPANTS = 200;

    public const int MAX_SHARES = 1_000_000;

    /**
     * @param list<string> $participants member ids, once each, in the order the shares are given
     * @param list<int>    $weights      one per participant: 1, shares, hundredths of a percent or minor units
     * @param ?Currency    $currency     the currency of the amounts, for a split by amounts only
     */
    private function __construct(
        public SplitMethod $method,
        public array $participants,
        public array $weights,
        public ?Currency $currency,
    ) {
    }

    /**
     * @throws InvalidGroup when no member is given, a member is given twice, or there are more than 200
     */
    public static function equally(string ...$memberIds): self
    {
        return self::checked(SplitMethod::Equally, array_values($memberIds), array_fill(0, \count($memberIds), 1));
    }

    /**
     * @param array<int> $shares by member id: 1 to 1 000 000 shares each
     *
     * @throws InvalidGroup when a count of shares or the members break a rule
     */
    public static function byShares(array $shares): self
    {
        foreach ($shares as $memberId => $count) {
            if ($count < 1 || $count > self::MAX_SHARES) {
                throw InvalidGroup::because(\sprintf('the shares of "%s", %d, are not 1 to %d', $memberId, $count, self::MAX_SHARES));
            }
        }

        return self::checked(SplitMethod::Shares, self::ids($shares), array_values($shares));
    }

    /**
     * @param array<string> $percentages by member id: a percentage above zero with two decimals at most, such as
     *                                   "33.34"; together they add up to exactly 100
     *
     * @throws InvalidGroup when a percentage or the members break a rule
     */
    public static function byPercentages(array $percentages): self
    {
        $weights = [];

        foreach ($percentages as $memberId => $percentage) {
            if (1 !== preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $percentage)) {
                throw InvalidGroup::because(\sprintf('the percentage of "%s", "%s", is not a number with two decimals at most', $memberId, $percentage));
            }

            [$whole, $fraction] = explode('.', $percentage.'.');
            $hundredths = (int) ($whole.str_pad($fraction, 2, '0'));

            if (0 === $hundredths) {
                throw InvalidGroup::because(\sprintf('the percentage of "%s" is zero', $memberId));
            }

            $weights[] = $hundredths;
        }

        if (10_000 !== array_sum($weights)) {
            throw InvalidGroup::because(\sprintf('the percentages add up to %s, not 100', self::percentage(array_sum($weights))));
        }

        return self::checked(SplitMethod::Percentages, self::ids($percentages), $weights);
    }

    /**
     * @param array<Money> $amounts by member id, in the currency of the expense, which they add up to
     *
     * @throws InvalidGroup when an amount, their currencies or the members break a rule
     */
    public static function byAmounts(array $amounts): self
    {
        $weights = [];
        $currency = null;

        foreach ($amounts as $memberId => $amount) {
            $currency ??= $amount->currency;

            if (!$amount->currency->equals($currency)) {
                throw InvalidGroup::because(\sprintf('the amount of "%s" is in %s, the others in %s', $memberId, $amount->currency->code, $currency->code));
            }

            $weights[] = Rules::amount($amount, \sprintf('the amount of "%s"', $memberId))->minorUnits;
        }

        return self::checked(SplitMethod::Amounts, self::ids($amounts), $weights, $currency);
    }

    /**
     * The percentages of a split by percentages, by participant, written as `byPercentages()` reads them.
     *
     * @return list<string>
     */
    public function percentages(): array
    {
        return array_map(self::percentage(...), $this->weights);
    }

    /**
     * @return list<Share> one per participant, in their order, adding up to the amount
     *
     * @throws InvalidGroup when the amount times a weight leaves the native integer
     */
    public function allocate(Money $amount): array
    {
        try {
            $amounts = $amount->allocate(...$this->weights);
        } catch (MoneyException) {
            throw InvalidGroup::because(\sprintf('%s %s is too large to share by these weights', $amount->toDecimal(), $amount->currency->code));
        }

        $shares = [];

        foreach ($amounts as $index => $share) {
            $shares[] = new Share($this->participants[$index], $share);
        }

        return $shares;
    }

    /**
     * @param list<string> $participants
     * @param list<int>    $weights
     */
    private static function checked(SplitMethod $method, array $participants, array $weights, ?Currency $currency = null): self
    {
        if ([] === $participants) {
            throw InvalidGroup::because('an expense is shared by one member or more');
        }

        if (\count($participants) > self::MAX_PARTICIPANTS) {
            throw InvalidGroup::because(\sprintf('an expense is shared by %d members at most', self::MAX_PARTICIPANTS));
        }

        foreach ($participants as $participant) {
            Rules::id($participant, 'a participant');
        }

        if (\count(array_unique($participants)) !== \count($participants)) {
            throw InvalidGroup::because('a member shares an expense once');
        }

        return new self($method, $participants, $weights, $currency);
    }

    /**
     * PHP turns a key such as "42" into an integer: the ids are read back as strings.
     *
     * @param array<mixed> $byMember
     *
     * @return list<string>
     */
    private static function ids(array $byMember): array
    {
        return array_map(strval(...), array_keys($byMember));
    }

    private static function percentage(int $hundredths): string
    {
        $text = \sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);

        return rtrim(rtrim($text, '0'), '.');
    }
}
