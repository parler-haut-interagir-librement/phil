<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Share;
use Phil\ExpenseSplit\Split;
use Phil\ExpenseSplit\SplitMethod;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Split::class)]
#[CoversClass(Share::class)]
final class SplitTest extends TestCase
{
    /**
     * @param list<Share> $shares
     *
     * @return array<string, int>
     */
    private function units(array $shares): array
    {
        $units = [];

        foreach ($shares as $share) {
            $units[$share->memberId] = $share->amount->minorUnits;
        }

        return $units;
    }

    public function testAnEqualSplitGivesTheUnitsLeftOverToTheEarliest(): void
    {
        $split = Split::equally('ana', 'ben', 'cleo');

        self::assertSame(SplitMethod::Equally, $split->method);
        self::assertSame(['ana', 'ben', 'cleo'], $split->participants);
        self::assertSame([1, 1, 1], $split->weights);
        self::assertNull($split->currency);
        self::assertSame(['ana' => 3334, 'ben' => 3333, 'cleo' => 3333], $this->units($split->allocate(Money::of(10_000, Currency::of('CAD')))));
        self::assertSame(['ana' => 4, 'ben' => 4, 'cleo' => 3], $this->units($split->allocate(Money::of(11, Currency::of('CAD')))));
    }

    public function testAnEqualSplitOfNamedArgumentsIsAList(): void
    {
        self::assertSame(['ana', 'ben'], Split::equally(...['first' => 'ana', 'second' => 'ben'])->participants);
    }

    public function testASplitByShares(): void
    {
        $split = Split::byShares(['ana' => 2, 'ben' => 1, 'cleo' => Split::MAX_SHARES]);

        self::assertSame(SplitMethod::Shares, $split->method);
        self::assertSame(['ana', 'ben', 'cleo'], $split->participants);
        self::assertSame([2, 1, 1_000_000], $split->weights);
        self::assertSame(['ana' => 67, 'ben' => 33], $this->units(Split::byShares(['ana' => 2, 'ben' => 1])->allocate(Money::of(100, Currency::of('CAD')))));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function badShareCounts(): iterable
    {
        yield 'zero' => [0];
        yield 'too many' => [Split::MAX_SHARES + 1];
    }

    #[DataProvider('badShareCounts')]
    public function testACountOfSharesOutOfRangeIsRefused(int $count): void
    {
        $this->expectExceptionObject(InvalidGroup::because(\sprintf('the shares of "ben", %d, are not 1 to 1000000', $count)));

        Split::byShares(['ana' => 1, 'ben' => $count]);
    }

    public function testASplitByPercentages(): void
    {
        $split = Split::byPercentages(['ana' => '33.34', 'ben' => '33.3', 'cleo' => '33.36']);

        self::assertSame(SplitMethod::Percentages, $split->method);
        self::assertSame([3334, 3330, 3336], $split->weights);
        self::assertSame(['33.34', '33.3', '33.36'], $split->percentages());
        self::assertSame(['ana' => 3334, 'ben' => 3330, 'cleo' => 3336], $this->units($split->allocate(Money::of(10_000, Currency::of('CAD')))));
        self::assertSame(['100'], Split::byPercentages(['ana' => '100.00'])->percentages());
        self::assertSame(['50', '50'], Split::byPercentages(['ana' => '50', 'ben' => '50.0'])->percentages());
        self::assertSame(['0.01', '99.99'], Split::byPercentages(['ana' => '0.01', 'ben' => '99.99'])->percentages());
        self::assertSame(['10', '90'], Split::byPercentages(['ana' => '010', 'ben' => '90'])->percentages());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPercentages(): iterable
    {
        yield 'three decimals' => ['50.001'];
        yield 'comma' => ['50,0'];
        yield 'sign' => ['+50'];
        yield 'four digits' => ['0050'];
        yield 'point alone' => ['50.'];
        yield 'new line' => ["50\n"];
    }

    #[DataProvider('badPercentages')]
    public function testAPercentageThatIsNotANumberIsRefused(string $percentage): void
    {
        $this->expectExceptionObject(InvalidGroup::because(\sprintf('the percentage of "ana", "%s", is not a number with two decimals at most', $percentage)));

        Split::byPercentages(['ana' => $percentage, 'ben' => '50']);
    }

    public function testAZeroPercentageIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the percentage of "ben" is zero'));

        Split::byPercentages(['ana' => '100', 'ben' => '0.00']);
    }

    public function testPercentagesThatDoNotAddUpTo100AreRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the percentages add up to 99.99, not 100'));

        Split::byPercentages(['ana' => '33.33', 'ben' => '66.66']);
    }

    public function testASplitByAmounts(): void
    {
        $cad = Currency::of('CAD');
        $split = Split::byAmounts(['ana' => Money::of(1000, $cad), 'ben' => Money::of(2000, $cad)]);

        self::assertSame(SplitMethod::Amounts, $split->method);
        self::assertSame([1000, 2000], $split->weights);
        self::assertSame($cad, $split->currency);
        self::assertSame(['ana' => 1000, 'ben' => 2000], $this->units($split->allocate(Money::of(3000, $cad))));
    }

    public function testAmountsInTwoCurrenciesAreRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the amount of "ben" is in USD, the others in CAD'));

        Split::byAmounts(['ana' => Money::of(1000, Currency::of('CAD')), 'ben' => Money::of(2000, Currency::of('USD'))]);
    }

    public function testAZeroAmountIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the amount of "ben", 0.00 CAD, is not above zero and at most 1000000000000 units'));

        Split::byAmounts(['ana' => Money::of(1000, Currency::of('CAD')), 'ben' => Money::of(0, Currency::of('CAD'))]);
    }

    public function testNumericIdsStayStrings(): void
    {
        $split = Split::byShares(['42' => 1, '7' => 2]);

        self::assertSame(['42', '7'], $split->participants);
        self::assertSame(['42', '7'], array_map(static fn (Share $share): string => $share->memberId, $split->allocate(Money::of(3, Currency::of('CAD')))));
    }

    public function testASplitWithoutParticipantsIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('an expense is shared by one member or more'));

        Split::equally();
    }

    public function testASplitOfTooManyParticipantsIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('an expense is shared by 200 members at most'));

        Split::equally(...array_map(static fn (int $index): string => 'm'.$index, range(0, Split::MAX_PARTICIPANTS)));
    }

    public function testTheMostParticipantsAreAccepted(): void
    {
        self::assertCount(Split::MAX_PARTICIPANTS, Split::equally(...array_map(static fn (int $index): string => 'm'.$index, range(1, Split::MAX_PARTICIPANTS)))->participants);
    }

    public function testAParticipantWithABadIdIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the id of a participant, "a b", is not 1 to 64 letters, digits, "-" or "_"'));

        Split::equally('ana', 'a b');
    }

    public function testAParticipantGivenTwiceIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('a member shares an expense once'));

        Split::equally('ana', 'ben', 'ana');
    }

    public function testAnAllocationBeyondTheNativeIntegerIsRefused(): void
    {
        $cad = Currency::of('CAD');
        $split = Split::byAmounts(['ana' => Money::of(1_000_000_000_000, $cad), 'ben' => Money::of(1, $cad)]);

        $this->expectExceptionObject(InvalidGroup::because('10000000000.00 CAD is too large to share by these weights'));

        $split->allocate(Money::of(1_000_000_000_000, $cad));
    }
}
