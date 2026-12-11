<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\Durations;
use Phil\AccountLifecycle\EraseMode;
use Phil\AccountLifecycle\Exception\InvalidPolicy;
use Phil\AccountLifecycle\LifecyclePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LifecyclePolicy::class)]
#[CoversClass(Durations::class)]
#[CoversClass(InvalidPolicy::class)]
final class LifecyclePolicyTest extends TestCase
{
    public function testTheDefaultsWarnAfterTwoYearsAndDeleteSixtyDaysLater(): void
    {
        $policy = new LifecyclePolicy();

        self::assertSame('P2Y0M0DT0H0M0S', $policy->inactivity->format('P%yY%mM%dDT%hH%iM%sS'));
        self::assertSame(60, $policy->notice->d);
        self::assertSame([30, 7], array_map(static fn (DateInterval $reminder): int => $reminder->d, $policy->reminders));
        self::assertNull($policy->deactivateBefore);
        self::assertNull($policy->relationNotice);
        self::assertSame(EraseMode::Delete, $policy->eraseMode);
        self::assertFalse($policy->warnWithoutVerifiedContact);
    }

    public function testTheDurationsAreCopies(): void
    {
        $notice = new DateInterval('P90D');
        $reminder = new DateInterval('P10D');
        $deactivate = new DateInterval('P20D');
        $relation = new DateInterval('P1Y');
        $inactivity = new DateInterval('P1Y');
        $policy = new LifecyclePolicy($inactivity, $notice, [$reminder], $deactivate, relationNotice: $relation);

        $notice->d = 1;
        $reminder->d = 1;
        $deactivate->d = 1;
        $relation->y = 9;
        $inactivity->y = 9;

        self::assertSame(90, $policy->notice->d);
        self::assertSame(10, $policy->reminders[0]->d);
        self::assertSame(20, $policy->deactivateBefore?->d);
        self::assertSame(1, $policy->relationNotice?->y);
        self::assertSame(1, $policy->inactivity->y);
    }

    public function testNoReminderIsAllowed(): void
    {
        self::assertSame([], new LifecyclePolicy(reminders: [])->reminders);
    }

    public function testEightRemindersAreTheMost(): void
    {
        $eight = array_map(static fn (int $days): DateInterval => new DateInterval('P'.$days.'D'), [50, 40, 30, 20, 10, 5, 2, 1]);

        self::assertCount(8, new LifecyclePolicy(reminders: $eight)->reminders);

        $this->expectException(InvalidPolicy::class);
        $this->expectExceptionMessageIsOrContains('a policy sends 8 reminders at most; got 9');
        new LifecyclePolicy(notice: new DateInterval('P90D'), reminders: [new DateInterval('P60D'), ...$eight]);
    }

    public function testADeactivationJustAfterTheWarningIsAllowed(): void
    {
        self::assertSame(59, new LifecyclePolicy(deactivateBefore: new DateInterval('P59D'))->deactivateBefore?->d);
    }

    public function testARelationNoticeEqualToTheNoticeIsAllowed(): void
    {
        self::assertSame(60, new LifecyclePolicy(relationNotice: new DateInterval('P60D'))->relationNotice?->d);
    }

    /**
     * @return iterable<string, array{Closure(): LifecyclePolicy, string}>
     */
    public static function invalidPolicies(): iterable
    {
        yield 'no inactivity' => [static fn (): LifecyclePolicy => new LifecyclePolicy(new DateInterval('PT0S')), 'the inactivity before the warning is longer than zero'];
        yield 'negative inactivity' => [static fn (): LifecyclePolicy => new LifecyclePolicy(self::negative('P1D')), 'the inactivity before the warning is longer than zero'];
        yield 'no notice' => [static fn (): LifecyclePolicy => new LifecyclePolicy(notice: new DateInterval('PT0S'), reminders: []), 'the notice before the erasure is longer than zero'];
        yield 'shorter relation notice' => [static fn (): LifecyclePolicy => new LifecyclePolicy(relationNotice: new DateInterval('P59D')), 'the notice after the end of a relation is at least the ordinary notice'];
        yield 'reminder of zero' => [static fn (): LifecyclePolicy => new LifecyclePolicy(reminders: [new DateInterval('PT0S')]), 'reminder 0 goes out before the erasure, longer than zero'];
        yield 'reminder as long as the notice' => [static fn (): LifecyclePolicy => new LifecyclePolicy(reminders: [new DateInterval('P60D')]), 'reminder 0 goes out after the warning'];
        yield 'reminders in the wrong order' => [static fn (): LifecyclePolicy => new LifecyclePolicy(reminders: [new DateInterval('P7D'), new DateInterval('P30D')]), 'reminder 1 goes out after the warning and the reminders before it, closer to the erasure'];
        yield 'reminder twice' => [static fn (): LifecyclePolicy => new LifecyclePolicy(reminders: [new DateInterval('P7D'), new DateInterval('P7D')]), 'reminder 1 goes out'];
        yield 'deactivation of zero' => [static fn (): LifecyclePolicy => new LifecyclePolicy(deactivateBefore: new DateInterval('PT0S')), 'the deactivation falls after the warning and before the erasure'];
        yield 'deactivation at the warning' => [static fn (): LifecyclePolicy => new LifecyclePolicy(deactivateBefore: new DateInterval('P60D')), 'the deactivation falls after the warning and before the erasure'];
    }

    /**
     * @param Closure(): LifecyclePolicy $policy
     */
    #[DataProvider('invalidPolicies')]
    public function testAnInvalidPolicyIsRefused(Closure $policy, string $message): void
    {
        $this->expectException(InvalidPolicy::class);
        $this->expectExceptionMessageIsOrContains('Invalid account lifecycle policy: '.$message);
        $policy();
    }

    public function testTheMessageNamesThePolicyAndEndsWithAPeriod(): void
    {
        $this->expectException(InvalidPolicy::class);
        $this->expectExceptionMessageIs('Invalid account lifecycle policy: the notice before the erasure is longer than zero.');
        new LifecyclePolicy(notice: new DateInterval('PT0S'), reminders: []);
    }

    public function testTheNoticeOfAnAccountIsTheLongerOneAfterARelationEnded(): void
    {
        $policy = new LifecyclePolicy(relationNotice: new DateInterval('P1Y'));
        $at = new DateTimeImmutable('2024-01-01');

        self::assertSame(60, $policy->noticeFor(new AccountSnapshot('a', $at, true))->d);
        self::assertSame(1, $policy->noticeFor(new AccountSnapshot('a', $at, true, $at))->y);
        self::assertSame(60, new LifecyclePolicy()->noticeFor(new AccountSnapshot('a', $at, true, $at))->d);
    }

    public function testDurationsCompareFromOneInstant(): void
    {
        self::assertSame(0, Durations::compare(new DateInterval('P1M'), new DateInterval('P31D')));
        self::assertSame(-1, Durations::compare(new DateInterval('P1D'), new DateInterval('PT25H')));
        self::assertSame(1, Durations::compare(new DateInterval('P1Y'), new DateInterval('P364D')));
        self::assertTrue(Durations::isPositive(new DateInterval('PT1S')));
        self::assertFalse(Durations::isPositive(new DateInterval('PT0S')));
    }

    private static function negative(string $spec): DateInterval
    {
        $interval = new DateInterval($spec);
        $interval->invert = 1;

        return $interval;
    }
}
