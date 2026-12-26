<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Application;

use Phil\DonationsBundle\Application\ConfiguredFunds;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\DonationsBundle\Domain\Fund\FundingGoal;
use Phil\DonationsBundle\Domain\Fund\GoalBasis;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredFunds::class)]
final class ConfiguredFundsTest extends TestCase
{
    use AssertsRefusal;

    public function testTheFundsOfTheConfiguration(): void
    {
        $funds = new ConfiguredFunds([
            'general' => self::config(['suggested' => ['25', '50.00'], 'tips' => [5, 10], 'goal' => ['basis' => 'annual_budget', 'starting' => '1200.50', 'steps' => ['budget' => '30000']]]),
            'drive' => self::config(['currency' => 'JPY', 'minimum' => '500', 'maximum' => '100000', 'monthly' => false]),
        ]);

        $general = $funds->find('general');
        self::assertInstanceOf(Fund::class, $general);
        self::assertSame('General fund', $general->title);
        self::assertSame(500, $general->minimum->minorUnits);
        self::assertSame(1_000_000, $general->maximum->minorUnits);
        self::assertSame([2_500, 5_000], array_map(static fn (Money $amount): int => $amount->minorUnits, $general->suggested));
        self::assertTrue($general->monthly);
        self::assertSame([5, 10], $general->tips->percents);
        self::assertInstanceOf(FundingGoal::class, $general->goal);
        self::assertSame(GoalBasis::AnnualBudget, $general->goal->basis);
        self::assertSame(120_050, $general->goal->starting->minorUnits);
        self::assertSame(3_000_000, $general->goal->milestones->milestones[0]->threshold);

        $drive = $funds->find('drive');
        self::assertInstanceOf(Fund::class, $drive);
        self::assertSame('JPY', $drive->currency->code);
        self::assertSame(500, $drive->minimum->minorUnits);
        self::assertFalse($drive->monthly);
        self::assertFalse($drive->tips->isOffered());
        self::assertNull($drive->goal);

        self::assertNull($funds->find('other'));
        self::assertSame([$general, $drive], $funds->all());
    }

    public function testAFundNamedByDigits(): void
    {
        $funds = new ConfiguredFunds([2027 => self::config()]);

        self::assertSame('2027', $funds->all()[0]->id);
        self::assertInstanceOf(Fund::class, $funds->find('2027'));
    }

    /**
     * @param array{title?: string, currency?: string, minimum?: string, maximum?: string, suggested?: list<string>, monthly?: bool, tips?: list<int>, goal?: ?array{basis: string, starting: string, steps: array<array-key, string>}} $changes
     */
    #[DataProvider('refused')]
    public function testRefused(array $changes, string $message): void
    {
        self::assertRefused(static fn (): mixed => new ConfiguredFunds(['general' => self::config($changes)]), $message);
    }

    /**
     * @return iterable<string, array{array{title?: string, currency?: string, minimum?: string, maximum?: string, suggested?: list<string>, monthly?: bool, tips?: list<int>, goal?: ?array{basis: string, starting: string, steps: array<array-key, string>}}, string}>
     */
    public static function refused(): iterable
    {
        yield 'an unknown currency' => [['currency' => 'XYZ'], 'The fund "general": '];
        yield 'an amount that is none' => [['minimum' => 'five'], 'The fund "general": '];
        yield 'an amount too precise' => [['maximum' => '10.001'], 'The fund "general": '];
        yield 'a goal measuring nothing known' => [['goal' => ['basis' => 'weekly', 'starting' => '0', 'steps' => ['a' => '10']]], 'measures a "balance" or an "annual_budget", not "weekly"'];
        yield 'a step that is no amount' => [['goal' => ['basis' => 'balance', 'starting' => '0', 'steps' => ['a' => 'ten']]], 'The fund "general": '];
        yield 'tips that do not rise' => [['tips' => [10, 5]], 'The percentages of a tip rise'];
    }

    /**
     * @param array{title?: string, currency?: string, minimum?: string, maximum?: string, suggested?: list<string>, monthly?: bool, tips?: list<int>, goal?: ?array{basis: string, starting: string, steps: array<array-key, string>}} $changes
     *
     * @return array{title: string, currency: string, minimum: string, maximum: string, suggested: list<string>, monthly: bool, tips: list<int>, goal: ?array{basis: string, starting: string, steps: array<array-key, string>}}
     */
    private static function config(array $changes = []): array
    {
        return $changes + [
            'title' => 'General fund',
            'currency' => 'CAD',
            'minimum' => '5',
            'maximum' => '10000.00',
            'suggested' => [],
            'monthly' => true,
            'tips' => [],
            'goal' => null,
        ];
    }
}
