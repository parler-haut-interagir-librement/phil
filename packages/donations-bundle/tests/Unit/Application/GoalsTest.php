<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\DonationsBundle\Application\ConfiguredFunds;
use Phil\DonationsBundle\Application\Goals;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryPledges;
use Phil\Milestones\Unlocks;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Goals::class)]
final class GoalsTest extends TestCase
{
    private InMemoryDonations $donations;

    private InMemoryPledges $pledges;

    private Goals $goals;

    #[Override]
    protected function setUp(): void
    {
        $this->donations = new InMemoryDonations();
        $this->pledges = new InMemoryPledges();
        $fund = static fn (string $basis): array => [
            'title' => 'Fund',
            'currency' => 'CAD',
            'minimum' => '1',
            'maximum' => '10000',
            'suggested' => [],
            'monthly' => true,
            'tips' => [],
            'goal' => ['basis' => $basis, 'starting' => '100', 'steps' => ['goal' => '1000']],
        ];
        $this->goals = new Goals(new ConfiguredFunds([
            'balance' => $fund('balance'),
            'budget' => $fund('annual_budget'),
            'plain' => ['goal' => null] + $fund('balance'),
        ]), $this->donations, $this->pledges);
    }

    public function testABalanceCountsEveryGiftNetOfRefunds(): void
    {
        $this->give('balance', 1, 20_000, '2020-01-01');
        $this->give('balance', 2, 5_000, '2026-11-30', Frequency::Monthly);
        $this->give('other', 3, 70_000, '2026-11-30');
        $refunded = $this->give('balance', 4, 3_000, '2026-11-30');
        $refunded->refund(Money::of(1_000, Currency::of('CAD')));

        $standing = $this->goals->standing('balance', new DateTimeImmutable('2026-12-01T00:00:00Z'));

        self::assertSame(10_000 + 20_000 + 5_000 + 2_000, $standing?->raised->minorUnits);
    }

    public function testAnAnnualBudgetCountsTheYearOfOneTimeGiftsAndTwelveMonthsOfEachActivePledge(): void
    {
        $now = new DateTimeImmutable('2026-12-01T00:00:00Z');
        $this->give('budget', 1, 20_000, '2025-11-30T23:59:59Z');
        $this->give('budget', 2, 4_000, '2025-12-01T00:00:00Z');
        $this->give('budget', 3, 1_500, '2026-11-01T00:00:00Z', Frequency::Monthly);
        $this->pledge('budget', 'A-3', 1_500);
        $paused = $this->pledge('budget', 'A-4', 9_000);
        $paused->pause();
        $this->pledge('other', 'A-5', 9_000);

        $standing = $this->goals->standing('budget', $now);

        self::assertSame(10_000 + 4_000 + 12 * 1_500, $standing?->raised->minorUnits);
    }

    public function testTheUnlocksReachTheStanding(): void
    {
        $unlocks = Unlocks::none()->with('goal', new DateTimeImmutable());

        self::assertCount(1, $this->goals->standing('balance', new DateTimeImmutable(), $unlocks)?->progress->unlocked() ?? []);
    }

    public function testNoGoalNoStanding(): void
    {
        self::assertNull($this->goals->standing('plain', new DateTimeImmutable()));
        self::assertNull($this->goals->standing('unknown', new DateTimeImmutable()));
    }

    private function give(string $fund, int $line, int $amount, string $at, Frequency $frequency = Frequency::OneTime): Donation
    {
        $donation = new Donation(
            Donation::idFor('A-'.$line, $line),
            $fund,
            Money::of($amount, Currency::of('CAD')),
            $frequency,
            'A-'.$line,
            null,
            new DateTimeImmutable($at),
            Frequency::Monthly === $frequency ? Pledge::idFor('A-'.$line, $fund) : null,
        );
        $this->donations->add($donation);

        return $donation;
    }

    private function pledge(string $fund, string $order, int $amount): Pledge
    {
        $pledge = new Pledge(Pledge::idFor($order, $fund), $fund, Money::of($amount, Currency::of('CAD')), null, new DateTimeImmutable('2026-11-01T00:00:00Z'));
        $this->pledges->add($pledge);

        return $pledge;
    }
}
