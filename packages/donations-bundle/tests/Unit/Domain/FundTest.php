<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use Closure;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\DonationsBundle\Domain\Fund\FundingGoal;
use Phil\DonationsBundle\Domain\Fund\GoalBasis;
use Phil\DonationsBundle\Domain\Fund\TipPolicy;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Fund::class)]
final class FundTest extends TestCase
{
    use AssertsRefusal;

    public function testAFundAndItsDefaults(): void
    {
        $fund = new Fund('general', 'General fund', self::cad(500), self::cad(1_000_000));

        self::assertSame('general', $fund->id);
        self::assertSame('General fund', $fund->title);
        self::assertSame('CAD', $fund->currency->code);
        self::assertSame([], $fund->suggested);
        self::assertTrue($fund->monthly);
        self::assertFalse($fund->tips->isOffered());
        self::assertNull($fund->goal);
        self::assertTrue($fund->allows(Frequency::OneTime));
        self::assertTrue($fund->allows(Frequency::Monthly));
    }

    public function testAOneTimeFund(): void
    {
        $fund = new Fund('drive', 'Drive', self::cad(500), self::cad(1_000_000), monthly: false, tips: TipPolicy::suggesting([10]));

        self::assertTrue($fund->allows(Frequency::OneTime));
        self::assertFalse($fund->allows(Frequency::Monthly));
        self::assertTrue($fund->tips->isOffered());
    }

    public function testTheBoundsOfAGift(): void
    {
        $fund = new Fund('general', 'General fund', self::cad(500), self::cad(10_000));

        self::assertFalse($fund->accepts(self::cad(499)));
        self::assertTrue($fund->accepts(self::cad(500)));
        self::assertTrue($fund->accepts(self::cad(10_000)));
        self::assertFalse($fund->accepts(self::cad(10_001)));
        self::assertFalse($fund->accepts(Money::of(1_000, Currency::of('USD'))));
    }

    public function testTheLimitsAreAccepted(): void
    {
        $suggested = array_map(self::cad(...), [1, 2, 3, 4, 5, 6, 7, 8]);
        $fund = new Fund(str_repeat('a', 64), str_repeat('é', 200), self::cad(1), self::cad(Fund::MAX_AMOUNT), $suggested);

        self::assertCount(8, $fund->suggested);
        self::assertTrue(new Fund('one', 'One', self::cad(7), self::cad(7), [self::cad(7)])->accepts(self::cad(7)));
    }

    public function testItsOwnGoal(): void
    {
        $goal = new FundingGoal('general', GoalBasis::Balance, self::cad(0), ['first' => self::cad(100)]);

        self::assertSame($goal, new Fund('general', 'General fund', self::cad(500), self::cad(10_000), goal: $goal)->goal);
    }

    /**
     * @param Closure(): Fund $make
     */
    #[DataProvider('refused')]
    public function testRefused(Closure $make, string $message): void
    {
        self::assertRefused(static fn (): mixed => $make(), $message);
    }

    /**
     * @return iterable<string, array{Closure(): Fund, string}>
     */
    public static function refused(): iterable
    {
        $cad = self::cad(...);

        yield 'an identifier with capitals' => [static fn (): Fund => new Fund('General', 'G', $cad(1), $cad(2)), 'A fund identifier'];
        yield 'an identifier too long' => [static fn (): Fund => new Fund(str_repeat('a', 65), 'G', $cad(1), $cad(2)), 'A fund identifier'];
        yield 'an identifier with a colon' => [static fn (): Fund => new Fund('a:b', 'G', $cad(1), $cad(2)), 'A fund identifier'];
        yield 'an identifier with a new line at its end' => [static fn (): Fund => new Fund("general\n", 'G', $cad(1), $cad(2)), 'A fund identifier'];
        yield 'a blank title' => [static fn (): Fund => new Fund('general', ' ', $cad(1), $cad(2)), 'The title of the fund "general"'];
        yield 'a title padded' => [static fn (): Fund => new Fund('general', 'General ', $cad(1), $cad(2)), 'The title'];
        yield 'a title too long' => [static fn (): Fund => new Fund('general', str_repeat('t', 201), $cad(1), $cad(2)), 'The title'];
        yield 'a title with a new line at its end' => [static fn (): Fund => new Fund('general', "General\n", $cad(1), $cad(2)), 'The title'];
        yield 'a minimum of zero' => [static fn (): Fund => new Fund('general', 'G', $cad(0), $cad(2)), 'takes gifts from a minimum of 1 minor unit'];
        yield 'a maximum below the minimum' => [static fn (): Fund => new Fund('general', 'G', $cad(3), $cad(2)), 'takes gifts'];
        yield 'a maximum too large' => [static fn (): Fund => new Fund('general', 'G', $cad(1), $cad(Fund::MAX_AMOUNT + 1)), 'takes gifts'];
        yield 'two currencies' => [static fn (): Fund => new Fund('general', 'G', $cad(1), Money::of(2, Currency::of('USD'))), 'in one currency'];
        yield 'nine suggestions' => [static fn (): Fund => new Fund('general', 'G', $cad(1), $cad(100), array_map($cad, [1, 2, 3, 4, 5, 6, 7, 8, 9])), 'suggests at most 8 amounts'];
        yield 'a suggestion below the minimum' => [static fn (): Fund => new Fund('general', 'G', $cad(5), $cad(100), [$cad(4)]), 'suggests rise'];
        yield 'a suggestion above the maximum' => [static fn (): Fund => new Fund('general', 'G', $cad(5), $cad(100), [$cad(101)]), 'suggests rise'];
        yield 'suggestions that do not rise' => [static fn (): Fund => new Fund('general', 'G', $cad(5), $cad(100), [$cad(10), $cad(10)]), 'suggests rise'];
        yield 'suggestions that fall' => [static fn (): Fund => new Fund('general', 'G', $cad(5), $cad(100), [$cad(20), $cad(10)]), 'suggests rise'];
        yield "another fund's goal" => [static fn (): Fund => new Fund('general', 'G', $cad(5), $cad(100), goal: new FundingGoal('other', GoalBasis::Balance, $cad(0), ['a' => $cad(10)])), 'is the goal of "other"'];
        yield 'a goal in another currency' => [static fn (): Fund => new Fund('general', 'G', $cad(5), $cad(100), goal: new FundingGoal('general', GoalBasis::Balance, Money::of(0, Currency::of('USD')), ['a' => Money::of(10, Currency::of('USD'))])), 'in USD, not its own in CAD'];
    }

    private static function cad(int $minor): Money
    {
        return Money::of($minor, Currency::of('CAD'));
    }
}
