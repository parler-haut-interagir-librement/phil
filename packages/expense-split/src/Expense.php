<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use DateTimeImmutable;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Internal\Rules;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * An expense one member paid for some of the group, always valid: its shares add up to what it cost the group, to
 * the unit. Paid in another currency, it keeps its amount as paid and the rate of the day it was paid.
 */
final readonly class Expense
{
    public const int MAX_TITLE = 200;

    public const int MAX_RECEIPT = 500;

    /** What the expense cost, in the currency of the group. */
    public Money $cost;

    /** @var list<Share> */
    public array $shares;

    private function __construct(
        public string $id,
        public string $title,
        public string $payerId,
        public Money $amount,
        public Split $split,
        public DateTimeImmutable $paidOn,
        public ?ExchangeRate $rate,
        public ?string $receipt,
        public ?Dispute $dispute,
    ) {
        $this->cost = $rate?->convert($amount) ?? $amount;
        $this->shares = $split->allocate($this->cost);
    }

    /**
     * @param Money             $amount  what was paid, in the currency it was paid in
     * @param DateTimeImmutable $paidOn  the day, as the payer saw it where they paid
     * @param ?ExchangeRate     $rate    from the currency of the amount to the group's, when they differ
     * @param ?string           $receipt where the application keeps the receipt, such as a file key; only the members
     *                                   the expense involves see it
     *
     * @throws InvalidGroup when a part breaks a rule
     */
    public static function of(
        string $id,
        string $title,
        string $payerId,
        Money $amount,
        Split $split,
        DateTimeImmutable $paidOn,
        ?ExchangeRate $rate = null,
        ?string $receipt = null,
        ?Dispute $dispute = null,
    ): self {
        Rules::amount($amount, 'the amount of an expense');

        if ($split->currency instanceof Currency) {
            if (!$split->currency->equals($amount->currency)) {
                throw InvalidGroup::because(\sprintf('the amounts of the split are in %s, the expense in %s', $split->currency->code, $amount->currency->code));
            }

            if (array_sum($split->weights) !== $amount->minorUnits) {
                throw InvalidGroup::because(\sprintf('the amounts of the split add up to %s, not to the expense, %s', Money::of(array_sum($split->weights), $amount->currency)->toDecimal(), $amount->toDecimal()));
            }
        }

        $expense = new self(
            Rules::id($id, 'an expense'),
            Rules::text($title, 'the title of an expense', self::MAX_TITLE),
            Rules::id($payerId, 'the payer'),
            $amount,
            $split,
            Rules::day($paidOn),
            $rate,
            null === $receipt ? null : Rules::text($receipt, 'the receipt of an expense', self::MAX_RECEIPT),
            $dispute,
        );

        if ($dispute instanceof Dispute && !$expense->involves($dispute->memberId)) {
            throw InvalidGroup::because(\sprintf('"%s" disputes an expense that does not involve them', $dispute->memberId));
        }

        return $expense;
    }

    /**
     * Whether the member paid the expense or shares it.
     */
    public function involves(string $memberId): bool
    {
        return $memberId === $this->payerId || \in_array($memberId, $this->split->participants, true);
    }

    /**
     * What the member owes of the expense, in the currency of the group; zero when they do not share it.
     */
    public function shareOf(string $memberId): Money
    {
        foreach ($this->shares as $share) {
            if ($share->memberId === $memberId) {
                return $share->amount;
            }
        }

        return Money::zero($this->cost->currency);
    }

    /**
     * The receipt, for a member the expense involves; null for anyone else, as for an expense without one.
     */
    public function receiptFor(string $memberId): ?string
    {
        return $this->involves($memberId) ? $this->receipt : null;
    }

    public function isDisputed(): bool
    {
        return $this->dispute instanceof Dispute;
    }

    /**
     * @throws InvalidGroup when the expense is already disputed, or does not involve the member
     */
    public function disputed(Dispute $dispute): self
    {
        if ($this->dispute instanceof Dispute) {
            throw InvalidGroup::because(\sprintf('the expense "%s" is already disputed by "%s"', $this->id, $this->dispute->memberId));
        }

        return self::of($this->id, $this->title, $this->payerId, $this->amount, $this->split, $this->paidOn, $this->rate, $this->receipt, $dispute);
    }

    /**
     * @throws InvalidGroup when the expense is not disputed
     */
    public function resolved(): self
    {
        if (!$this->dispute instanceof Dispute) {
            throw InvalidGroup::because(\sprintf('the expense "%s" is not disputed', $this->id));
        }

        return new self($this->id, $this->title, $this->payerId, $this->amount, $this->split, $this->paidOn, $this->rate, $this->receipt, null);
    }
}
