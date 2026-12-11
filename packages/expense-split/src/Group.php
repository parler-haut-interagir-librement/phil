<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Exception\UnknownEntry;
use Phil\ExpenseSplit\Internal\Rules;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * A group that shares expenses, a team on a weekend of play or friends on a trip, always valid: its members, the
 * expenses they paid for one another, and the reimbursements they recorded. Every change returns a new group.
 *
 * The balances add up to zero, to the unit, in the currency of the group; a disputed expense counts in none of them
 * until it is resolved.
 */
final readonly class Group
{
    public const int MAX_NAME = 100;

    public const int MAX_MEMBERS = Split::MAX_PARTICIPANTS;

    public const int MAX_EXPENSES = 10_000;

    public const int MAX_SETTLEMENTS = 10_000;

    /**
     * @param list<Member>     $members
     * @param list<Expense>    $expenses
     * @param list<Settlement> $settlements
     */
    private function __construct(
        public string $id,
        public string $name,
        public Currency $currency,
        public array $members,
        public array $expenses,
        public array $settlements,
    ) {
    }

    /**
     * @param list<Member>     $members     their ids unique
     * @param list<Expense>    $expenses    their ids unique, paid and shared by members, costing the group in its
     *                                      currency
     * @param list<Settlement> $settlements their ids unique, between members, in the currency of the group
     *
     * @throws InvalidGroup when a part breaks a rule; the message names its place, such as `expenses[3]`
     */
    public static function of(string $id, string $name, Currency $currency, array $members = [], array $expenses = [], array $settlements = []): self
    {
        $id = Rules::id($id, 'a group');
        $name = Rules::text($name, 'the name of a group', self::MAX_NAME);
        self::unique(array_map(static fn (Member $member): string => $member->id, $members), 'members', self::MAX_MEMBERS);
        $known = array_flip(array_map(static fn (Member $member): string => $member->id, $members));

        foreach ($expenses as $index => $expense) {
            $path = 'expenses['.$index.']';

            foreach ([$expense->payerId, ...$expense->split->participants] as $memberId) {
                if (!isset($known[$memberId])) {
                    throw InvalidGroup::at($path, \sprintf('"%s" is not a member', $memberId));
                }
            }

            if (!$expense->cost->currency->equals($currency)) {
                throw InvalidGroup::at($path, \sprintf('it costs the group %s, not %s: give the rate of the day', $expense->cost->currency->code, $currency->code));
            }
        }

        self::unique(array_map(static fn (Expense $expense): string => $expense->id, $expenses), 'expenses', self::MAX_EXPENSES);

        foreach ($settlements as $index => $settlement) {
            $path = 'settlements['.$index.']';

            foreach ([$settlement->fromId, $settlement->toId] as $memberId) {
                if (!isset($known[$memberId])) {
                    throw InvalidGroup::at($path, \sprintf('"%s" is not a member', $memberId));
                }
            }

            if (!$settlement->amount->currency->equals($currency)) {
                throw InvalidGroup::at($path, \sprintf('it is in %s, not in %s', $settlement->amount->currency->code, $currency->code));
            }
        }

        self::unique(array_map(static fn (Settlement $settlement): string => $settlement->id, $settlements), 'settlements', self::MAX_SETTLEMENTS);

        return new self($id, $name, $currency, $members, $expenses, $settlements);
    }

    /**
     * @throws InvalidGroup when the name breaks a rule
     */
    public function renamed(string $name): self
    {
        return new self($this->id, Rules::text($name, 'the name of a group', self::MAX_NAME), $this->currency, $this->members, $this->expenses, $this->settlements);
    }

    /**
     * @throws InvalidGroup when the id is taken, or the group is full
     */
    public function withMember(Member $member): self
    {
        return self::of($this->id, $this->name, $this->currency, [...$this->members, $member], $this->expenses, $this->settlements);
    }

    /**
     * A member leaves the group only before anything involves them: once they paid, shared or settled, the history
     * needs them.
     *
     * @throws UnknownEntry when the group has no such member
     * @throws InvalidGroup when an expense or a settlement involves the member
     */
    public function withoutMember(string $memberId): self
    {
        $this->member($memberId);

        foreach ($this->expenses as $expense) {
            if ($expense->involves($memberId)) {
                throw InvalidGroup::because(\sprintf('"%s" is in the expense "%s"', $memberId, $expense->id));
            }
        }

        foreach ($this->settlements as $settlement) {
            if (\in_array($memberId, [$settlement->fromId, $settlement->toId], true)) {
                throw InvalidGroup::because(\sprintf('"%s" is in the settlement "%s"', $memberId, $settlement->id));
            }
        }

        return new self($this->id, $this->name, $this->currency, array_values(array_filter($this->members, static fn (Member $member): bool => $member->id !== $memberId)), $this->expenses, $this->settlements);
    }

    /**
     * @throws UnknownEntry when the group has no such member
     */
    public function member(string $memberId): Member
    {
        foreach ($this->members as $member) {
            if ($member->id === $memberId) {
                return $member;
            }
        }

        throw UnknownEntry::member($memberId);
    }

    /**
     * @throws InvalidGroup when the id is taken, a member is unknown, the expense costs the group another currency,
     *                      or the group is full
     */
    public function withExpense(Expense $expense): self
    {
        return self::of($this->id, $this->name, $this->currency, $this->members, [...$this->expenses, $expense], $this->settlements);
    }

    /**
     * An expense entered by mistake goes; to correct one, remove it and add the right one under a new id.
     *
     * @throws UnknownEntry when the group has no such expense
     */
    public function withoutExpense(string $expenseId): self
    {
        $this->expense($expenseId);

        return new self($this->id, $this->name, $this->currency, $this->members, array_values(array_filter($this->expenses, static fn (Expense $expense): bool => $expense->id !== $expenseId)), $this->settlements);
    }

    /**
     * @throws UnknownEntry when the group has no such expense
     */
    public function expense(string $expenseId): Expense
    {
        foreach ($this->expenses as $expense) {
            if ($expense->id === $expenseId) {
                return $expense;
            }
        }

        throw UnknownEntry::expense($expenseId);
    }

    /**
     * The expenses the member paid or shares, the only ones whose receipts and participants they need to see.
     *
     * @return list<Expense>
     */
    public function expensesInvolving(string $memberId): array
    {
        return array_values(array_filter($this->expenses, static fn (Expense $expense): bool => $expense->involves($memberId)));
    }

    /**
     * @return list<Expense>
     */
    public function disputedExpenses(): array
    {
        return array_values(array_filter($this->expenses, static fn (Expense $expense): bool => $expense->isDisputed()));
    }

    /**
     * @throws UnknownEntry when the group has no such expense
     * @throws InvalidGroup when it is already disputed, or does not involve the member who disputes it
     */
    public function withDispute(string $expenseId, Dispute $dispute): self
    {
        return $this->replacing($this->expense($expenseId)->disputed($dispute));
    }

    /**
     * @throws UnknownEntry when the group has no such expense
     * @throws InvalidGroup when it is not disputed
     */
    public function withDisputeResolved(string $expenseId): self
    {
        return $this->replacing($this->expense($expenseId)->resolved());
    }

    /**
     * @throws InvalidGroup when the id is taken, a member is unknown, the amount is in another currency, or the
     *                      group is full
     */
    public function withSettlement(Settlement $settlement): self
    {
        return self::of($this->id, $this->name, $this->currency, $this->members, $this->expenses, [...$this->settlements, $settlement]);
    }

    /**
     * @throws UnknownEntry when the group has no such settlement
     */
    public function withoutSettlement(string $settlementId): self
    {
        $settlements = array_values(array_filter($this->settlements, static fn (Settlement $settlement): bool => $settlement->id !== $settlementId));

        if (\count($settlements) === \count($this->settlements)) {
            throw UnknownEntry::settlement($settlementId);
        }

        return new self($this->id, $this->name, $this->currency, $this->members, $this->expenses, $settlements);
    }

    /**
     * @throws UnknownEntry when the group has no such member
     */
    public function statement(string $memberId): Statement
    {
        return array_find($this->statements(), static fn (Statement $statement): bool => $statement->memberId === $memberId)
            ?? throw UnknownEntry::member($memberId);
    }

    /**
     * @return list<Statement> one per member, in their order
     */
    public function statements(): array
    {
        $positions = array_flip(array_map(static fn (Member $member): string => $member->id, $this->members));
        // In minor units, by position. The limits on amounts and counts keep every sum inside the native integer.
        $paid = array_fill(0, \count($this->members), 0);
        $owed = $paid;
        $sent = $paid;
        $received = $paid;
        $disputed = $paid;

        foreach ($this->expenses as $expense) {
            $payer = $positions[$expense->payerId];

            if ($expense->isDisputed()) {
                $disputed[$payer] += $expense->cost->minorUnits;

                foreach ($expense->shares as $share) {
                    $disputed[$positions[$share->memberId]] -= $share->amount->minorUnits;
                }
            } else {
                $paid[$payer] += $expense->cost->minorUnits;

                foreach ($expense->shares as $share) {
                    $owed[$positions[$share->memberId]] += $share->amount->minorUnits;
                }
            }
        }

        foreach ($this->settlements as $settlement) {
            $sent[$positions[$settlement->fromId]] += $settlement->amount->minorUnits;
            $received[$positions[$settlement->toId]] += $settlement->amount->minorUnits;
        }

        $statements = [];

        foreach ($this->members as $position => $member) {
            $statements[] = new Statement(
                $member->id,
                Money::of($paid[$position], $this->currency),
                Money::of($owed[$position], $this->currency),
                Money::of($sent[$position], $this->currency),
                Money::of($received[$position], $this->currency),
                Money::of($disputed[$position], $this->currency),
            );
        }

        return $statements;
    }

    /**
     * @return list<Transfer> the reimbursements that would even every balance, as `SettlementPlan` proposes them
     */
    public function settlementPlan(): array
    {
        return SettlementPlan::for($this->statements());
    }

    /**
     * Whether every balance is zero; a dispute still open may change that.
     */
    public function isSettled(): bool
    {
        return [] === $this->settlementPlan();
    }

    private function replacing(Expense $replacement): self
    {
        $expenses = array_map(static fn (Expense $expense): Expense => $expense->id === $replacement->id ? $replacement : $expense, $this->expenses);

        return new self($this->id, $this->name, $this->currency, $this->members, $expenses, $this->settlements);
    }

    /**
     * @param list<string> $ids
     */
    private static function unique(array $ids, string $what, int $maximum): void
    {
        if (\count($ids) > $maximum) {
            throw InvalidGroup::at($what, \sprintf('more than %d', $maximum));
        }

        // `array_unique()` keeps the first of each id: what it drops are the repeats, by their place.
        $repeats = array_diff_key($ids, array_unique($ids));
        $index = array_key_first($repeats);

        if (null !== $index) {
            throw InvalidGroup::at($what.'['.$index.']', \sprintf('the id "%s" is taken', $repeats[$index]));
        }
    }
}
