<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use DateTimeImmutable;
use Phil\ExpenseSplit\Dispute;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Exception\UnknownEntry;
use Phil\ExpenseSplit\Expense;
use Phil\ExpenseSplit\Group;
use Phil\ExpenseSplit\Member;
use Phil\ExpenseSplit\Settlement;
use Phil\ExpenseSplit\Split;
use Phil\ExpenseSplit\Statement;
use Phil\ExpenseSplit\Transfer;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Group::class)]
#[CoversClass(Statement::class)]
#[CoversClass(Transfer::class)]
final class GroupTest extends TestCase
{
    /**
     * @param list<Statement> $statements
     *
     * @return array<string, list<int>> paid, owed, sent, received, disputed and balance, by member
     */
    private function units(array $statements): array
    {
        $units = [];

        foreach ($statements as $statement) {
            $units[$statement->memberId] = [
                $statement->paid->minorUnits,
                $statement->owed->minorUnits,
                $statement->sent->minorUnits,
                $statement->received->minorUnits,
                $statement->disputed->minorUnits,
                $statement->balance()->minorUnits,
            ];
        }

        return $units;
    }

    /**
     * @param list<Transfer> $transfers
     *
     * @return list<string>
     */
    private function plan(array $transfers): array
    {
        return array_map(static fn (Transfer $transfer): string => \sprintf('%s→%s %s %s', $transfer->fromId, $transfer->toId, $transfer->amount->toDecimal(), $transfer->amount->currency->code), $transfers);
    }

    public function testAGroupKeepsItsParts(): void
    {
        $group = Group::of('weekend', ' Weekend  of play ', Currency::of('CAD'));

        self::assertSame(['weekend', 'Weekend of play', 'CAD', [], [], []], [$group->id, $group->name, $group->currency->code, $group->members, $group->expenses, $group->settlements]);
        self::assertSame('Game night', $group->renamed(' Game  night ')->name);
        self::assertSame($group->currency, $group->renamed('Game night')->currency);
    }

    public function testTheStatementsTellWhatEachPaidOwedAndSettled(): void
    {
        $group = Groups::weekend();

        self::assertSame([
            'ana' => [10_000, 7766, 0, 500, 0, 1734],
            'ben' => [6863, 5333, 0, 0, 0, 1530],
            'cleo' => [3000, 6764, 500, 0, 0, -3264],
        ], $this->units($group->statements()));
        self::assertSame([6863, 5333, 0, 0, 0, 1530], $this->units([$group->statement('ben')])['ben']);
        self::assertSame('CAD', $group->statement('ben')->paid->currency->code);
    }

    public function testThePlanEvensEveryBalance(): void
    {
        $group = Groups::weekend();

        self::assertSame(['cleo→ana 17.34 CAD', 'cleo→ben 15.30 CAD'], $this->plan($group->settlementPlan()));
        self::assertFalse($group->isSettled());

        $settled = $group
            ->withSettlement(Settlement::of('s2', 'cleo', 'ana', Groups::cad(1734), new DateTimeImmutable()))
            ->withSettlement(Settlement::of('s3', 'cleo', 'ben', Groups::cad(1530), new DateTimeImmutable()));

        self::assertSame([], $settled->settlementPlan());
        self::assertTrue($settled->isSettled());
        self::assertTrue(Groups::empty()->isSettled());
    }

    public function testADisputedExpenseCountsOnlyInDispute(): void
    {
        $group = Groups::weekend()->withDispute('rental', Dispute::of('ben', 'Never rented', new DateTimeImmutable()));

        self::assertSame([
            'ana' => [10_000, 6766, 0, 500, -1000, 2734],
            'ben' => [6863, 3333, 0, 0, -2000, 3530],
            'cleo' => [0, 6764, 500, 0, 3000, -6264],
        ], $this->units($group->statements()));
        self::assertSame(['rental'], array_map(static fn (Expense $expense): string => $expense->id, $group->disputedExpenses()));
        self::assertSame(['groceries', 'gas', 'rental'], array_map(static fn (Expense $expense): string => $expense->id, $group->expenses));

        $resolved = $group->withDisputeResolved('rental');

        self::assertSame([], $resolved->disputedExpenses());
        self::assertSame($this->units(Groups::weekend()->statements()), $this->units($resolved->statements()));
        self::assertSame(['groceries', 'gas', 'rental'], array_map(static fn (Expense $expense): string => $expense->id, $resolved->expenses));
    }

    public function testEverySumAddsUp(): void
    {
        $group = Groups::empty()
            ->withExpense(Expense::of('a', 'A', 'ana', Groups::cad(300), Split::equally('ana', 'ben', 'cleo'), new DateTimeImmutable()))
            ->withExpense(Expense::of('b', 'B', 'ana', Groups::cad(600), Split::equally('ana', 'ben', 'cleo'), new DateTimeImmutable()))
            ->withExpense(Expense::of('c', 'C', 'ben', Groups::cad(30), Split::equally('ana', 'ben', 'cleo'), new DateTimeImmutable(), dispute: Dispute::of('cleo', 'No', new DateTimeImmutable())))
            ->withExpense(Expense::of('d', 'D', 'ben', Groups::cad(60), Split::equally('ana', 'ben', 'cleo'), new DateTimeImmutable(), dispute: Dispute::of('cleo', 'No', new DateTimeImmutable())))
            ->withSettlement(Settlement::of('s1', 'cleo', 'ana', Groups::cad(100), new DateTimeImmutable()))
            ->withSettlement(Settlement::of('s2', 'cleo', 'ana', Groups::cad(50), new DateTimeImmutable()));

        self::assertSame([
            'ana' => [900, 300, 0, 150, -30, 450],
            'ben' => [0, 300, 0, 0, 60, -300],
            'cleo' => [0, 300, 150, 0, -30, -150],
        ], self::units($group->statements()));
    }

    public function testADisputeByAMemberNotInvolvedIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('"cleo" disputes an expense that does not involve them'));

        Groups::empty()
            ->withExpense(Expense::of('pizza', 'Pizza', 'ana', Groups::cad(2000), Split::equally('ana', 'ben'), new DateTimeImmutable()))
            ->withDispute('pizza', Dispute::of('cleo', 'Not there', new DateTimeImmutable()));
    }

    public function testADisputeOfAnUnknownExpenseIsRefused(): void
    {
        $this->expectExceptionObject(UnknownEntry::expense('pizza'));

        Groups::weekend()->withDispute('pizza', Dispute::of('ana', 'Not there', new DateTimeImmutable()));
    }

    public function testTheExpensesInvolvingAMember(): void
    {
        $group = Groups::weekend()->withMember(Member::of('dan', 'Dan'));

        self::assertSame(['groceries', 'gas', 'rental'], array_map(static fn (Expense $expense): string => $expense->id, $group->expensesInvolving('ana')));
        self::assertSame(['groceries', 'gas', 'rental'], array_map(static fn (Expense $expense): string => $expense->id, $group->expensesInvolving('cleo')));
        self::assertSame(['groceries', 'gas', 'rental'], array_map(static fn (Expense $expense): string => $expense->id, $group->expensesInvolving('ben')));
        self::assertSame([], $group->expensesInvolving('dan'));
        $withDan = $group->withExpense(Expense::of('pizza', 'Pizza', 'dan', Groups::cad(100), Split::equally('dan'), new DateTimeImmutable()));
        self::assertSame([0], array_keys($withDan->expensesInvolving('dan')));
        self::assertSame(['groceries'], array_map(static fn (Expense $expense): string => $expense->id, Groups::weekend()->withoutExpense('gas')->withoutExpense('rental')->expensesInvolving('ben')));
    }

    public function testMembersComeAndGoBeforeAnythingInvolvesThem(): void
    {
        $group = Groups::weekend()->withMember(Member::of('dan', 'Dan'));

        self::assertSame(['ana', 'ben', 'cleo', 'dan'], array_map(static fn (Member $member): string => $member->id, $group->members));
        self::assertSame('Dan', $group->member('dan')->name);
        self::assertSame([0, 0, 0, 0, 0, 0], $this->units([$group->statement('dan')])['dan']);
        self::assertSame(['ana', 'ben', 'cleo'], array_map(static fn (Member $member): string => $member->id, $group->withoutMember('dan')->members));
        self::assertSame(['ana', 'cleo', 'dan'], array_map(static fn (Member $member): string => $member->id, $group->withoutExpense('groceries')->withoutExpense('gas')->withoutExpense('rental')->withoutMember('ben')->members));
    }

    public function testAMemberInAnExpenseStays(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('"ben" is in the expense "groceries"'));

        Groups::weekend()->withoutMember('ben');
    }

    public function testAMemberInASettlementStays(): void
    {
        $group = Groups::empty()->withSettlement(Settlement::of('s1', 'ben', 'cleo', Groups::cad(100), new DateTimeImmutable()));

        try {
            $group->withoutMember('ben');
            self::fail('A member who paid a settlement left.');
        } catch (InvalidGroup $invalidGroup) {
            self::assertSame('"ben" is in the settlement "s1"', $invalidGroup->reason);
        }

        $this->expectExceptionObject(InvalidGroup::because('"cleo" is in the settlement "s1"'));

        $group->withoutMember('cleo');
    }

    public function testAnUnknownMemberIsNamed(): void
    {
        $this->expectExceptionObject(UnknownEntry::member('dan'));

        Groups::weekend()->withoutMember('dan');
    }

    public function testTheStatementOfAnUnknownMemberIsRefused(): void
    {
        $this->expectExceptionObject(UnknownEntry::member('dan'));

        Groups::weekend()->statement('dan');
    }

    public function testAMemberIdIsTakenOnce(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('members[3]', 'the id "ben" is taken'));

        Groups::weekend()->withMember(Member::of('ben', 'Benoît'));
    }

    public function testAGroupHoldsAtMost200Members(): void
    {
        $members = array_map(static fn (int $index): Member => Member::of('m'.$index, 'M'), range(1, Group::MAX_MEMBERS));
        $group = Group::of('g', 'Big', Currency::of('CAD'), $members);

        self::assertCount(200, $group->members);

        $this->expectExceptionObject(InvalidGroup::at('members', 'more than 200'));

        $group->withMember(Member::of('m0', 'M'));
    }

    public function testExpensesComeAndGo(): void
    {
        $group = Groups::weekend();

        self::assertSame('Gas', $group->expense('gas')->title);
        self::assertSame(['groceries', 'rental'], array_map(static fn (Expense $expense): string => $expense->id, $group->withoutExpense('gas')->expenses));
    }

    public function testAnUnknownExpenseIsNamed(): void
    {
        $this->expectExceptionObject(UnknownEntry::expense('pizza'));

        Groups::weekend()->withoutExpense('pizza');
    }

    public function testAnExpenseIdIsTakenOnce(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('expenses[3]', 'the id "gas" is taken'));

        Groups::weekend()->withExpense(Expense::of('gas', 'More gas', 'ana', Groups::cad(100), Split::equally('ana'), new DateTimeImmutable()));
    }

    public function testAnExpensePaidByAStrangerIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('expenses[3]', '"dan" is not a member'));

        Groups::weekend()->withExpense(Expense::of('pizza', 'Pizza', 'dan', Groups::cad(100), Split::equally('ana'), new DateTimeImmutable()));
    }

    public function testAnExpenseSharedWithAStrangerIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('expenses[0]', '"dan" is not a member'));

        Groups::empty()->withExpense(Expense::of('pizza', 'Pizza', 'ana', Groups::cad(100), Split::equally('ana', 'dan'), new DateTimeImmutable()));
    }

    public function testAnExpenseCostingAnotherCurrencyIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('expenses[0]', 'it costs the group USD, not CAD: give the rate of the day'));

        Groups::empty()->withExpense(Expense::of('pizza', 'Pizza', 'ana', Money::of(100, Currency::of('USD')), Split::equally('ana'), new DateTimeImmutable()));
    }

    public function testSettlementsComeAndGo(): void
    {
        $group = Groups::weekend()->withSettlement(Settlement::of('s2', 'ben', 'ana', Groups::cad(100), new DateTimeImmutable()));

        self::assertSame(['s1', 's2'], array_map(static fn (Settlement $settlement): string => $settlement->id, $group->settlements));
        self::assertSame(['s2'], array_map(static fn (Settlement $settlement): string => $settlement->id, $group->withoutSettlement('s1')->settlements));
        self::assertSame(['s1'], array_map(static fn (Settlement $settlement): string => $settlement->id, $group->withoutSettlement('s2')->settlements));
    }

    public function testAnUnknownSettlementIsNamed(): void
    {
        $this->expectExceptionObject(UnknownEntry::settlement('s9'));

        Groups::weekend()->withoutSettlement('s9');
    }

    public function testASettlementIdIsTakenOnce(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('settlements[1]', 'the id "s1" is taken'));

        Groups::weekend()->withSettlement(Settlement::of('s1', 'ben', 'ana', Groups::cad(100), new DateTimeImmutable()));
    }

    public function testASettlementFromAStrangerIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('settlements[1]', '"dan" is not a member'));

        Groups::weekend()->withSettlement(Settlement::of('s2', 'dan', 'ana', Groups::cad(100), new DateTimeImmutable()));
    }

    public function testASettlementToAStrangerIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('settlements[1]', '"dan" is not a member'));

        Groups::weekend()->withSettlement(Settlement::of('s2', 'ana', 'dan', Groups::cad(100), new DateTimeImmutable()));
    }

    public function testASettlementInAnotherCurrencyIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::at('settlements[1]', 'it is in USD, not in CAD'));

        Groups::weekend()->withSettlement(Settlement::of('s2', 'ana', 'ben', Money::of(100, Currency::of('USD')), new DateTimeImmutable()));
    }

    public function testAGroupBreakingARuleIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the id of a group, "a b", is not 1 to 64 letters, digits, "-" or "_"'));

        Group::of('a b', 'Weekend', Currency::of('CAD'));
    }

    public function testANameTooLongIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the name of a group is longer than 100 characters'));

        Groups::empty()->renamed(str_repeat('a', 101));
    }
}
