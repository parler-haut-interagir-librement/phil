<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use LogicException;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\Action;
use Phil\AccountLifecycle\Decision;
use Phil\AccountLifecycle\Exception\InvalidAccount;
use Phil\AccountLifecycle\Lifecycle;
use Phil\AccountLifecycle\LifecyclePolicy;
use Phil\AccountLifecycle\LifecycleState;
use Phil\AccountLifecycle\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Lifecycle::class)]
#[CoversClass(Decision::class)]
final class LifecycleTest extends TestCase
{
    private const string FORMAT = 'Y-m-d\TH:i:s.u';

    public function testAnAccountActiveRecentlyIsLookedAtWhenItsWarningFallsDue(): void
    {
        $decision = new Lifecycle()->decide($this->account('2024-12-04T10:00:00'), null, false, $this->at('2026-12-04T09:59:59'));

        self::assertSame(Action::None, $decision->action);
        self::assertNull($decision->state);
        self::assertSame('2026-12-04T10:00:00.000000', $decision->nextCheckAt?->format(self::FORMAT));
        self::assertNull($decision->reminder);
    }

    public function testAnAccountInactiveForTwoYearsIsWarned(): void
    {
        $decision = new Lifecycle()->decide($this->account('2024-12-04T10:00:00'), null, false, $this->at('2026-12-04T10:00:00.250000'));
        $state = $decision->state;

        self::assertSame(Action::Warn, $decision->action);
        self::assertNotNull($state);
        self::assertSame('a', $state->accountId);
        self::assertSame(Stage::Warned, $state->stage);
        self::assertSame('2026-12-04T10:00:00.000000', $state->warnedAt->format(self::FORMAT));
        self::assertSame('2027-02-02T10:00:00.000000', $state->eraseAt->format(self::FORMAT));
        self::assertSame('2027-01-03T10:00:00.000000', $state->nextCheckAt->format(self::FORMAT));
        self::assertSame($state->nextCheckAt, $decision->nextCheckAt);
        self::assertSame(0, $state->remindersSent);
        self::assertFalse($state->silent);
        self::assertNull($state->deactivatedAt);
        self::assertSame(0, $state->revision);
    }

    public function testALateRunTakesNothingFromTheNotice(): void
    {
        $state = new Lifecycle()->decide($this->account('2024-01-01T00:00:00'), null, false, $this->at('2026-12-04T10:00:00'))->state;

        self::assertSame('2027-02-02T10:00:00.000000', $state?->eraseAt->format(self::FORMAT));
    }

    public function testTheEndOfARelationGivesItsLongerNoticeAndAWarningWithoutVerifiedContact(): void
    {
        $lifecycle = new Lifecycle(new LifecyclePolicy(relationNotice: new DateInterval('P1Y')));
        $account = new AccountSnapshot('a', $this->at('2020-01-01T00:00:00'), false, $this->at('2024-12-04T10:00:00'));

        self::assertSame(Action::None, $lifecycle->decide($account, null, false, $this->at('2026-12-04T09:00:00'))->action);

        $state = $lifecycle->decide($account, null, false, $this->at('2026-12-04T10:00:00'))->state;

        self::assertSame('2027-12-04T10:00:00.000000', $state?->eraseAt->format(self::FORMAT));
        self::assertFalse($state->silent);
    }

    public function testAnAccountWithoutVerifiedContactGoesItsWaySilently(): void
    {
        $state = new Lifecycle()->decide($this->account('2024-01-01T00:00:00', false), null, false, $this->at('2026-12-04T10:00:00'))->state;

        self::assertNotNull($state);
        self::assertTrue($state->silent);
        self::assertSame($state->eraseAt, $state->nextCheckAt);
    }

    public function testThePolicyMayWarnAnAccountWithoutVerifiedContact(): void
    {
        $lifecycle = new Lifecycle(new LifecyclePolicy(warnWithoutVerifiedContact: true));
        $state = $lifecycle->decide($this->account('2024-01-01T00:00:00', false), null, false, $this->at('2026-12-04T10:00:00'))->state;

        self::assertFalse($state?->silent);
    }

    public function testAnExemptAccountNeverEntersTheLifecycle(): void
    {
        $decision = new Lifecycle()->decide($this->account('2000-01-01T00:00:00'), null, true, $this->at('2026-12-04T10:00:00'));

        self::assertSame(Action::None, $decision->action);
        self::assertNull($decision->state);
        self::assertNull($decision->nextCheckAt);
    }

    public function testAnExemptionReactivatesAWarnedAccount(): void
    {
        $state = $this->warned();
        $decision = new Lifecycle()->decide($this->account('2024-01-01T00:00:00'), $state, true, $this->at('2026-12-05T10:00:00'));

        self::assertSame(Action::Reactivate, $decision->action);
        self::assertSame($state, $decision->state);
        self::assertNull($decision->nextCheckAt);
    }

    public function testActivityAfterTheWarningReactivatesTheAccountEvenPastItsErasure(): void
    {
        $lifecycle = new Lifecycle();

        self::assertSame(Action::Reactivate, $lifecycle->decide($this->account('2026-12-04T10:00:01'), $this->warned(), false, $this->at('2026-12-05T10:00:00'))->action);
        self::assertSame(Action::Reactivate, $lifecycle->decide($this->account('2027-02-03T00:00:00'), $this->warned(), false, $this->at('2027-03-01T00:00:00'))->action);
        self::assertSame(Action::None, $lifecycle->decide($this->account('2026-12-04T10:00:00'), $this->warned(), false, $this->at('2026-12-05T10:00:00'))->action);
    }

    public function testARelationEndedAfterTheWarningReactivatesTheAccount(): void
    {
        $account = new AccountSnapshot('a', $this->at('2024-01-01T00:00:00'), true, $this->at('2026-12-10T00:00:00'));

        self::assertSame(Action::Reactivate, new Lifecycle()->decide($account, $this->warned(), false, $this->at('2026-12-11T00:00:00'))->action);
    }

    public function testAStateOfAnotherAccountIsRefused(): void
    {
        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('the state of account "a" was given with account "b"');
        new Lifecycle()->decide(new AccountSnapshot('b', $this->at('2024-01-01T00:00:00'), true), $this->warned(), false, $this->at('2026-12-05T00:00:00'));
    }

    public function testNothingHappensBeforeTheFirstReminder(): void
    {
        $state = $this->warned();
        $decision = new Lifecycle()->decide($this->account('2024-01-01T00:00:00'), $state, false, $this->at('2027-01-03T09:59:59'));

        self::assertSame(Action::None, $decision->action);
        self::assertSame($state, $decision->state);
        self::assertSame($state->nextCheckAt, $decision->nextCheckAt);
    }

    public function testTheFirstReminderGoesOutThirtyDaysBeforeTheErasure(): void
    {
        $decision = new Lifecycle()->decide($this->account('2024-01-01T00:00:00'), $this->warned(revision: 4), false, $this->at('2027-01-03T10:00:00'));
        $state = $decision->state;

        self::assertSame(Action::Remind, $decision->action);
        self::assertSame(0, $decision->reminder);
        self::assertSame(1, $state?->remindersSent);
        self::assertSame('2027-01-26T10:00:00.000000', $state->nextCheckAt->format(self::FORMAT));
        self::assertSame($state->nextCheckAt, $decision->nextCheckAt);
        self::assertSame(4, $state->revision);
        self::assertSame(Stage::Warned, $state->stage);
        self::assertSame('2027-02-02T10:00:00.000000', $state->eraseAt->format(self::FORMAT));
        self::assertSame('2026-12-04T10:00:00.000000', $state->warnedAt->format(self::FORMAT));
    }

    public function testMissedRemindersAreSkippedForTheClosest(): void
    {
        $decision = new Lifecycle()->decide($this->account('2024-01-01T00:00:00'), $this->warned(), false, $this->at('2027-01-30T00:00:00'));

        self::assertSame(Action::Remind, $decision->action);
        self::assertSame(1, $decision->reminder);
        self::assertSame(2, $decision->state?->remindersSent);
        self::assertSame('2027-02-02T10:00:00.000000', $decision->nextCheckAt?->format(self::FORMAT));
    }

    public function testAReminderAlreadySentIsNotSentAgain(): void
    {
        $state = $this->warned(remindersSent: 1, next: '2027-01-26T10:00:00');
        $decision = new Lifecycle()->decide($this->account('2024-01-01T00:00:00'), $state, false, $this->at('2027-01-20T00:00:00'));

        self::assertSame(Action::None, $decision->action);
        self::assertSame($state, $decision->state);
    }

    public function testTheAccountIsErasedAtTheEndOfItsNotice(): void
    {
        $lifecycle = new Lifecycle();
        $account = $this->account('2024-01-01T00:00:00');

        self::assertSame(Action::Remind, $lifecycle->decide($account, $this->warned(), false, $this->at('2027-02-02T09:59:59'))->action);

        $state = $this->warned();
        $decision = $lifecycle->decide($account, $state, false, $this->at('2027-02-02T10:00:00'));

        self::assertSame(Action::Erase, $decision->action);
        self::assertSame($state, $decision->state);
        self::assertNull($decision->nextCheckAt);
    }

    public function testThePolicyMayDeactivateTheAccountBeforeItsErasure(): void
    {
        $lifecycle = new Lifecycle(new LifecyclePolicy(deactivateBefore: new DateInterval('P14D')));
        $account = $this->account('2024-01-01T00:00:00');
        $warned = $lifecycle->decide($account, null, false, $this->at('2026-12-04T10:00:00'))->state;
        self::assertNotNull($warned);
        self::assertSame('2027-01-03T10:00:00.000000', $warned->nextCheckAt->format(self::FORMAT));

        $reminded = $lifecycle->decide($account, $warned, false, $this->at('2027-01-03T10:00:00'))->state;
        self::assertSame('2027-01-19T10:00:00.000000', $reminded?->nextCheckAt->format(self::FORMAT));
        self::assertSame('2027-01-19T10:00:00.000000', $lifecycle->deactivateAt($reminded)?->format(self::FORMAT));

        self::assertSame(Action::None, $lifecycle->decide($account, $reminded, false, $this->at('2027-01-19T09:59:59'))->action);

        $decision = $lifecycle->decide($account, $reminded->atRevision(2), false, $this->at('2027-01-19T10:00:00.5'));
        $deactivated = $decision->state;

        self::assertSame(Action::Deactivate, $decision->action);
        self::assertSame(Stage::Deactivated, $deactivated?->stage);
        self::assertSame('2027-01-19T10:00:00.500000', $deactivated->deactivatedAt?->format(self::FORMAT));
        self::assertSame('2027-01-26T10:00:00.000000', $deactivated->nextCheckAt->format(self::FORMAT));
        self::assertSame($deactivated->nextCheckAt, $decision->nextCheckAt);
        self::assertSame(1, $deactivated->remindersSent);
        self::assertSame(2, $deactivated->revision);
        self::assertFalse($deactivated->silent);

        self::assertSame(Action::None, $lifecycle->decide($account, $deactivated, false, $this->at('2027-01-20T00:00:00'))->action);

        $last = $lifecycle->decide($account, $deactivated, false, $this->at('2027-01-26T10:00:00'));
        self::assertSame(Action::Remind, $last->action);
        self::assertSame(Stage::Deactivated, $last->state?->stage);
        self::assertSame($deactivated->deactivatedAt, $last->state->deactivatedAt);
        self::assertSame('2027-02-02T10:00:00.000000', $last->state->nextCheckAt->format(self::FORMAT));

        self::assertSame(Action::Reactivate, $lifecycle->decide($this->account('2027-01-27T00:00:00'), $last->state, false, $this->at('2027-01-28T00:00:00'))->action);
    }

    public function testTheDeactivationComesBeforeAReminderDueTheSameMoment(): void
    {
        $lifecycle = new Lifecycle(new LifecyclePolicy(deactivateBefore: new DateInterval('P14D')));
        $decision = $lifecycle->decide($this->account('2024-01-01T00:00:00'), $this->warned(), false, $this->at('2027-01-27T00:00:00'));

        self::assertSame(Action::Deactivate, $decision->action);
        self::assertSame(0, $decision->state?->remindersSent);
        self::assertSame('2027-01-03T10:00:00.000000', $decision->nextCheckAt?->format(self::FORMAT));
    }

    public function testTheErasureComesBeforeTheDeactivation(): void
    {
        $lifecycle = new Lifecycle(new LifecyclePolicy(deactivateBefore: new DateInterval('P14D')));

        self::assertSame(Action::Erase, $lifecycle->decide($this->account('2024-01-01T00:00:00'), $this->warned(), false, $this->at('2027-02-02T10:00:00'))->action);
    }

    public function testASilentAccountGetsNoReminderButIsDeactivatedAndErased(): void
    {
        $lifecycle = new Lifecycle(new LifecyclePolicy(deactivateBefore: new DateInterval('P14D')));
        $account = $this->account('2024-01-01T00:00:00', false);
        $warned = $lifecycle->decide($account, null, false, $this->at('2026-12-04T10:00:00'))->state;

        self::assertNotNull($warned);
        self::assertSame('2027-01-19T10:00:00.000000', $warned->nextCheckAt->format(self::FORMAT));
        self::assertSame(Action::None, $lifecycle->decide($account, $warned, false, $this->at('2027-01-10T00:00:00'))->action);

        $deactivated = $lifecycle->decide($account, $warned, false, $this->at('2027-01-19T10:00:00'));
        self::assertSame(Action::Deactivate, $deactivated->action);
        self::assertTrue($deactivated->state?->silent);
        self::assertSame($deactivated->state->eraseAt, $deactivated->nextCheckAt);

        self::assertSame(Action::None, $lifecycle->decide($account, $deactivated->state, false, $this->at('2027-01-30T00:00:00'))->action);
        self::assertSame(Action::Erase, $lifecycle->decide($account, $deactivated->state, false, $this->at('2027-02-02T10:00:00'))->action);
    }

    public function testANextLookMovedByAPolicyChangeIsSavedWithNothingToDo(): void
    {
        $state = $this->warned(revision: 3);
        $decision = new Lifecycle(new LifecyclePolicy(reminders: []))->decide($this->account('2024-01-01T00:00:00'), $state, false, $this->at('2026-12-10T00:00:00'));

        self::assertSame(Action::None, $decision->action);
        self::assertNotSame($state, $decision->state);
        self::assertSame('2027-02-02T10:00:00.000000', $decision->state?->nextCheckAt->format(self::FORMAT));
        self::assertSame($decision->state->nextCheckAt, $decision->nextCheckAt);
        self::assertSame([3, 0, Stage::Warned, false, null], [$decision->state->revision, $decision->state->remindersSent, $decision->state->stage, $decision->state->silent, $decision->state->deactivatedAt]);
        self::assertSame($state->warnedAt, $decision->state->warnedAt);
        self::assertSame($state->eraseAt, $decision->state->eraseAt);
    }

    public function testADecisionWithoutStateRefusesToGiveOne(): void
    {
        $decision = new Lifecycle()->decide($this->account('2026-12-01T00:00:00'), null, false, $this->at('2026-12-04T10:00:00'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('The decision "none" carries no lifecycle state.');
        $decision->requireState();
    }

    public function testNothingBringsBackAnAccountWhoseErasureHasStarted(): void
    {
        $erasing = $this->warned()->erasing();
        $lifecycle = new Lifecycle();

        foreach ([[$this->account('2026-12-05T00:00:00'), false], [$this->account('2020-01-01T00:00:00'), true]] as [$account, $exempt]) {
            $decision = $lifecycle->decide($account, $erasing, $exempt, $this->at('2026-12-06T00:00:00'));

            self::assertSame([Action::Erase, $erasing, null], [$decision->action, $decision->state, $decision->nextCheckAt]);
        }
    }

    public function testADecisionGivesItsState(): void
    {
        $state = $this->warned();

        self::assertSame($state, new Decision(Action::Erase, $state, null)->requireState());
    }

    public function testThePolicyDeactivatesNothingWithoutADeactivationDelay(): void
    {
        self::assertNull(new Lifecycle()->deactivateAt($this->warned()));
    }

    private function account(string $lastActivity, bool $verifiedContact = true): AccountSnapshot
    {
        return new AccountSnapshot('a', $this->at($lastActivity), $verifiedContact);
    }

    private function warned(int $remindersSent = 0, string $next = '2027-01-03T10:00:00', int $revision = 1): LifecycleState
    {
        return new LifecycleState('a', Stage::Warned, $this->at('2026-12-04T10:00:00'), $this->at('2027-02-02T10:00:00'), $this->at($next), $remindersSent, revision: $revision);
    }

    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment.'+00:00');
    }
}
