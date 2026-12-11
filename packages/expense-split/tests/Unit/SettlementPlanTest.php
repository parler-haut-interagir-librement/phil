<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use Phil\ExpenseSplit\SettlementPlan;
use Phil\ExpenseSplit\Statement;
use Phil\ExpenseSplit\Transfer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SettlementPlan::class)]
final class SettlementPlanTest extends TestCase
{
    /**
     * @param array<string, int> $balances by member id, in cents
     *
     * @return list<string>
     */
    private function plan(array $balances): array
    {
        $statements = [];

        foreach ($balances as $memberId => $units) {
            $zero = Groups::cad(0);
            $statements[] = $units >= 0
                ? new Statement($memberId, Groups::cad($units), $zero, $zero, $zero, $zero)
                : new Statement($memberId, $zero, Groups::cad(-$units), $zero, $zero, $zero);
        }

        return array_map(static fn (Transfer $transfer): string => \sprintf('%s→%s %d', $transfer->fromId, $transfer->toId, $transfer->amount->minorUnits), SettlementPlan::for($statements));
    }

    public function testNothingIsProposedWhenEveryoneIsEven(): void
    {
        self::assertSame([], $this->plan([]));
        self::assertSame([], $this->plan(['ana' => 0, 'ben' => 0]));
    }

    public function testTheLargestDebtPaysTheLargestCreditFirst(): void
    {
        self::assertSame(['dan→ben 50', 'cleo→ana 30', 'dan→ana 10'], $this->plan(['ana' => 40, 'ben' => 50, 'cleo' => -30, 'dan' => -60]));
    }

    public function testAStepCanEvenBothSides(): void
    {
        self::assertSame(['ben→ana 25', 'dan→cleo 10'], $this->plan(['ana' => 25, 'ben' => -25, 'cleo' => 10, 'dan' => -10]));
    }

    public function testTheEarliestMemberGoesFirstOnATie(): void
    {
        self::assertSame(['ben→ana 10', 'dan→cleo 10'], $this->plan(['ana' => 10, 'ben' => -10, 'cleo' => 10, 'dan' => -10]));
        self::assertSame(['cleo→ana 10', 'dan→ben 10'], $this->plan(['ana' => 10, 'ben' => 10, 'cleo' => -10, 'dan' => -10]));
    }

    public function testUnbalancedStatementsAreEvenedAsFarAsTheyGo(): void
    {
        self::assertSame([], self::plan(['ana' => 10]));
        self::assertSame([], self::plan(['ana' => -10, 'ben' => 0]));
        self::assertSame(['ben→ana 4'], self::plan(['ana' => 10, 'ben' => -4]));
        self::assertSame(['ben→ana 10'], self::plan(['ana' => 10, 'ben' => -14]));
    }

    public function testOneDebtorPaysEveryone(): void
    {
        self::assertSame(['ana→ben 30', 'ana→cleo 20', 'ana→dan 10'], $this->plan(['ana' => -60, 'ben' => 30, 'cleo' => 20, 'dan' => 10]));
    }

    public function testNoMoreThanOneTransferLessThanMembers(): void
    {
        $plan = $this->plan(['a' => 7, 'b' => -3, 'c' => 11, 'd' => -5, 'e' => -10, 'f' => 2, 'g' => -2]);

        self::assertLessThanOrEqual(6, \count($plan));
        self::assertSame(['e→c 10', 'd→a 5', 'b→a 2', 'g→f 2', 'b→c 1'], $plan);
    }
}
