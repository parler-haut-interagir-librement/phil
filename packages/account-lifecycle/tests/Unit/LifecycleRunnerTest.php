<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\Action;
use Phil\AccountLifecycle\Contract\AccountSourceInterface;
use Phil\AccountLifecycle\Contract\ExemptionRuleInterface;
use Phil\AccountLifecycle\Contract\LifecycleStateStoreInterface;
use Phil\AccountLifecycle\EraseMode;
use Phil\AccountLifecycle\Event\AccountDeactivated;
use Phil\AccountLifecycle\Event\AccountErased;
use Phil\AccountLifecycle\Event\AccountReactivated;
use Phil\AccountLifecycle\Event\AccountWarned;
use Phil\AccountLifecycle\Event\ReminderSent;
use Phil\AccountLifecycle\Exception\InvalidPolicy;
use Phil\AccountLifecycle\Exception\StaleLifecycleState;
use Phil\AccountLifecycle\ExemptTags;
use Phil\AccountLifecycle\InMemoryLifecycleStateStore;
use Phil\AccountLifecycle\KeepAliveTokens;
use Phil\AccountLifecycle\Lifecycle;
use Phil\AccountLifecycle\LifecyclePolicy;
use Phil\AccountLifecycle\LifecycleRunner;
use Phil\AccountLifecycle\LifecycleState;
use Phil\AccountLifecycle\Notice;
use Phil\AccountLifecycle\NoticeKind;
use Phil\AccountLifecycle\RunReport;
use Phil\AccountLifecycle\SharedGuardianActivity;
use Phil\AccountLifecycle\Stage;
use Phil\AccountLifecycle\Tests\Fixtures\FailingDispatcher;
use Phil\AccountLifecycle\Tests\Fixtures\FrozenClock;
use Phil\AccountLifecycle\Tests\Fixtures\InMemoryAccountSource;
use Phil\AccountLifecycle\Tests\Fixtures\RacingAccountSource;
use Phil\AccountLifecycle\Tests\Fixtures\RecordingDeactivator;
use Phil\AccountLifecycle\Tests\Fixtures\RecordingDispatcher;
use Phil\AccountLifecycle\Tests\Fixtures\RecordingEraser;
use Phil\AccountLifecycle\Tests\Fixtures\RecordingLogger;
use Phil\AccountLifecycle\Tests\Fixtures\RecordingNotices;
use Phil\AccountLifecycle\Tests\Fixtures\RepeatingAccountSource;
use Phil\AccountLifecycle\Tests\Fixtures\StaleStore;
use Phil\Ddd\Event\DomainEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(LifecycleRunner::class)]
#[CoversClass(RunReport::class)]
#[CoversClass(Notice::class)]
#[CoversClass(AccountWarned::class)]
#[CoversClass(ReminderSent::class)]
#[CoversClass(AccountDeactivated::class)]
#[CoversClass(AccountErased::class)]
#[CoversClass(AccountReactivated::class)]
final class LifecycleRunnerTest extends TestCase
{
    private const string KEY = 'k1-0123456789abcdef0123456789abcdef';

    private FrozenClock $clock;

    private InMemoryAccountSource $accounts;

    private InMemoryLifecycleStateStore $states;

    private RecordingNotices $notices;

    private RecordingEraser $eraser;

    private RecordingDeactivator $deactivator;

    private RecordingDispatcher $dispatcher;

    private KeepAliveTokens $tokens;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock('2026-12-04T10:00:00+00:00');
        $this->accounts = new InMemoryAccountSource();
        $this->states = new InMemoryLifecycleStateStore();
        $this->notices = new RecordingNotices();
        $this->eraser = new RecordingEraser($this->accounts);
        $this->deactivator = new RecordingDeactivator();
        $this->dispatcher = new RecordingDispatcher();
        $this->tokens = new KeepAliveTokens([self::KEY]);
    }

    public function testARunWarnsTheInactiveAccounts(): void
    {
        $this->accounts->add($this->account('old', '2024-12-04T10:00:00'), $this->account('recent', '2024-12-04T10:00:01'));

        $report = $this->runner()->run();

        self::assertSame(1, $report->examined);
        self::assertSame(1, $report->count(Action::Warn));
        self::assertSame(0, $report->count(Action::Erase));
        self::assertTrue($report->complete);
        self::assertFalse($report->hasFailures());

        self::assertCount(1, $this->notices->sent);
        $notice = $this->notices->sent[0];
        self::assertSame(NoticeKind::Warning, $notice->kind);
        self::assertSame('old', $notice->accountId);
        self::assertSame('2027-02-02T10:00:00+00:00', $notice->eraseAt->format(\DATE_ATOM));
        self::assertNull($notice->deactivateAt);
        self::assertSame(EraseMode::Delete, $notice->eraseMode);
        self::assertTrue($notice->verifiedContact);
        self::assertNull($notice->reminder);
        self::assertSame('old', $this->tokens->verify($notice->keepAliveToken)?->accountId);

        $state = $this->states->find('old');
        self::assertSame(1, $state?->revision);
        self::assertNull($this->states->find('recent'));
        self::assertEquals([new AccountWarned('old', $state->eraseAt, false, $this->clock->now())], $this->dispatcher->events);
    }

    public function testAnAccountNoNoticeCanReachIsSetOnItsWaySilently(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00', verified: false));

        $this->runner()->run();

        self::assertSame([], $this->notices->sent);
        self::assertTrue($this->states->find('a')?->silent);
        self::assertInstanceOf(AccountWarned::class, $this->dispatcher->events[0]);
        self::assertTrue($this->dispatcher->events[0]->silent);
    }

    public function testRemindersFollowWithTheTokenOfTheWarning(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner();
        $runner->run();

        $this->clock->advance('+30 days');
        $report = $runner->run();

        self::assertSame(1, $report->count(Action::Remind));
        self::assertCount(2, $this->notices->sent);
        $reminder = $this->notices->sent[1];
        self::assertSame(NoticeKind::Reminder, $reminder->kind);
        self::assertSame(0, $reminder->reminder);
        self::assertSame($this->notices->sent[0]->keepAliveToken, $reminder->keepAliveToken);
        self::assertSame(2, $this->states->find('a')?->revision);
        self::assertEquals(new ReminderSent('a', 0, $reminder->eraseAt, $this->clock->now()), $this->dispatcher->events[1]);

        $this->clock->advance('+1 day');
        $report = $runner->run();
        self::assertSame(1, $report->examined);
        self::assertSame(1, $report->count(Action::None));
        self::assertCount(2, $this->notices->sent);
        self::assertSame(2, $this->states->find('a')?->revision);
    }

    public function testTheAccountIsErasedAtTheEndOfItsNotice(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner();
        $runner->run();

        $this->clock->advance('+60 days');
        $report = $runner->run();

        self::assertSame(1, $report->count(Action::Erase));
        self::assertSame([['a', EraseMode::Delete]], $this->eraser->erased);
        self::assertNull($this->states->find('a'));
        self::assertEquals(new AccountErased('a', EraseMode::Delete, $this->clock->now()), $this->dispatcher->events[1]);
        self::assertSame(0, $runner->run()->examined);
    }

    public function testThePolicyChoosesTheEraseMode(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner(new LifecyclePolicy(reminders: [], eraseMode: EraseMode::Anonymize));
        $runner->run();
        self::assertSame(EraseMode::Anonymize, $this->notices->sent[0]->eraseMode);

        $this->clock->advance('+60 days');
        $runner->run();

        self::assertSame([['a', EraseMode::Anonymize]], $this->eraser->erased);
    }

    public function testAFailedNoticeLeavesTheStateForTheNextRun(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'), $this->account('b', '2020-01-01T00:00:00'));
        $this->notices->failFor = ['a'];
        $runner = $this->runner();

        $report = $runner->run();

        self::assertSame(2, $report->examined);
        self::assertSame(1, $report->count(Action::Warn));
        self::assertSame(['a' => 'RuntimeException: The mail server is down.'], $report->failures);
        self::assertTrue($report->hasFailures());
        self::assertNull($this->states->find('a'));
        self::assertNotNull($this->states->find('b'));

        $this->notices->failFor = [];
        $this->clock->advance('+1 hour');
        $runner->run();

        self::assertSame('2027-02-02T11:00:00+00:00', $this->states->find('a')?->eraseAt->format(\DATE_ATOM));
    }

    public function testAStaleStateIsReportedAsAFailure(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->states->save(new LifecycleState('a', Stage::Warned, $this->clock->now()->modify('-31 days'), $this->clock->now()->modify('+29 days'), $this->clock->now()->modify('-1 day')));
        $states = new class($this->states) extends StaleStore {};

        $report = $this->runner(states: $states)->run();

        self::assertStringStartsWith(StaleLifecycleState::class.': ', $report->failures['a'] ?? '');
        self::assertCount(1, $this->notices->sent);
    }

    public function testAKeepAliveLinkFollowedWhileTheRunDecidesPreventsTheErasure(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->runner()->run();
        $token = $this->notices->sent[0]->keepAliveToken;
        $this->clock->advance('+60 days');
        $racing = new RacingAccountSource($this->accounts, function () use ($token): void {
            self::assertTrue($this->runner()->keepAlive($token));
        });

        $report = $this->runner(accounts: $racing)->run();

        self::assertStringStartsWith(StaleLifecycleState::class.': ', $report->failures['a'] ?? '');
        self::assertSame([], $this->eraser->erased);
        self::assertNull($this->states->find('a'));
        self::assertSame($this->clock->now(), $this->accounts->find('a')?->lastActivityAt);
    }

    public function testActivityRecordedBeforeTheClaimReleasesTheErasure(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->runner()->run();
        $this->clock->advance('+60 days');
        $racing = new RacingAccountSource($this->accounts, function (): void {
            $this->accounts->markActive('a', $this->clock->now());
        });

        $report = $this->runner(accounts: $racing)->run();

        self::assertSame([1, 0, 1], [$report->count(Action::Reactivate), $report->count(Action::Erase), $report->examined]);
        self::assertFalse($report->hasFailures());
        self::assertSame([], $this->eraser->erased);
        self::assertNull($this->states->find('a'));
        self::assertEquals(new AccountReactivated('a', false, false, $this->clock->now()), $this->dispatcher->events[1]);
        self::assertCount(2, $this->dispatcher->events);
    }

    public function testAnAccountGoneBeforeTheClaimIsNotErasedAgain(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->runner()->run();
        $this->clock->advance('+60 days');
        $racing = new RacingAccountSource($this->accounts, function (): void {
            $this->accounts->remove('a');
        });

        $report = $this->runner(accounts: $racing)->run();

        self::assertSame([1, 0], [$report->count(Action::None), $report->count(Action::Erase)]);
        self::assertSame([], $this->eraser->erased);
        self::assertNull($this->states->find('a'));
    }

    public function testAnErasureOnceStartedCannotBeKeptAndFinishesAtTheNextLook(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner(new LifecyclePolicy(deactivateBefore: new DateInterval('P14D')), $this->deactivator);
        $runner->run();

        $this->clock->set('2027-01-19T10:00:00+00:00');
        $runner->run();
        $this->clock->set('2027-02-02T10:00:00+00:00');
        $this->eraser->failFor = ['a'];

        $report = $runner->run();

        self::assertSame('RuntimeException: The erasure was interrupted.', $report->failures['a'] ?? null);
        $erasing = $this->states->find('a');
        self::assertSame([Stage::Erasing, 3], [$erasing?->stage, $erasing?->revision]);
        self::assertFalse($runner->keepAlive($this->notices->sent[0]->keepAliveToken));
        self::assertSame('2020-01-01T00:00:00+00:00', $this->accounts->find('a')?->lastActivityAt->format(\DATE_ATOM));

        $this->eraser->failFor = [];
        $this->accounts->markActive('a', $this->clock->now());

        self::assertSame(Action::Erase, $runner->process('a')->action);
        self::assertSame([['a', EraseMode::Delete]], $this->eraser->erased);
        self::assertSame(['deactivate a'], $this->deactivator->calls);
        self::assertNull($this->states->find('a'));
    }

    public function testAnErasureThatFailsAfterTheAccountIsGoneIsTakenUpAgain(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner();
        $runner->run();

        $this->clock->advance('+60 days');
        $this->eraser->failOnceAfterRemoving = ['a'];

        self::assertSame(['a'], array_keys($runner->run()->failures));
        self::assertNull($this->accounts->find('a'));
        $this->dispatcher->events = [];

        $report = $runner->run();

        self::assertSame(1, $report->count(Action::Erase));
        self::assertFalse($report->hasFailures());
        self::assertSame([['a', EraseMode::Delete], ['a', EraseMode::Delete]], $this->eraser->erased);
        self::assertEquals([new AccountErased('a', EraseMode::Delete, $this->clock->now())], $this->dispatcher->events);
        self::assertNull($this->states->find('a'));
    }

    public function testEachAccountIsLookedAtOncePerRun(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->states->save(new LifecycleState('a', Stage::Warned, $this->clock->now()->modify('-31 days'), $this->clock->now()->modify('+29 days'), $this->clock->now()->modify('-1 day')));

        $report = $this->runner()->run();

        self::assertSame(1, $report->examined);
        self::assertSame(1, $report->count(Action::Remind));
        self::assertCount(1, $this->notices->sent);
        self::assertTrue($report->complete);
    }

    public function testTheAccountsComeByPagesOfAHundred(): void
    {
        foreach (range(1, 250) as $i) {
            $this->accounts->add($this->account(\sprintf('m%03d', $i), '2020-01-01T00:00:00'));
        }

        $report = $this->runner()->run();

        self::assertSame(250, $report->examined);
        self::assertSame(250, $report->count(Action::Warn));
        self::assertTrue($report->complete);
        self::assertSame([[null, 100], ['m100', 100], ['m200', 100]], $this->accounts->pages);

        $this->clock->advance('+30 days');
        $this->accounts->pages = [];
        $report = $this->runner()->run();

        self::assertSame(250, $report->count(Action::Remind));
        self::assertSame(250, $report->examined);
    }

    public function testAFullLastPageAsksForOneMore(): void
    {
        foreach (range(1, 200) as $i) {
            $this->accounts->add($this->account(\sprintf('m%03d', $i), '2020-01-01T00:00:00'));
        }

        $this->runner()->run();

        self::assertSame([[null, 100], ['m100', 100], ['m200', 100]], $this->accounts->pages);
    }

    public function testARunStopsAtItsLimit(): void
    {
        foreach (range(1, 150) as $i) {
            $this->accounts->add($this->account(\sprintf('m%03d', $i), '2020-01-01T00:00:00'));
        }

        $report = $this->runner()->run(120);

        self::assertSame(120, $report->examined);
        self::assertFalse($report->complete);
        self::assertNull($this->states->find('m121'));
        self::assertNotNull($this->states->find('m120'));

        self::assertTrue($this->runner()->run(150)->complete);
        self::assertNotNull($this->states->find('m150'));
    }

    public function testALimitReachedOnTheDueStatesSkipsTheInactiveAccounts(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'), $this->account('b', '2020-01-01T00:00:00'));
        $this->states->save(new LifecycleState('b', Stage::Warned, $this->clock->now()->modify('-31 days'), $this->clock->now()->modify('+29 days'), $this->clock->now()->modify('-1 day')));

        $report = $this->runner()->run(1);

        self::assertSame(1, $report->examined);
        self::assertFalse($report->complete);
        self::assertSame(1, $report->count(Action::Remind));
        self::assertNull($this->states->find('a'));
    }

    public function testAnExactLimitIsComplete(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));

        self::assertTrue($this->runner()->run(1)->complete);
    }

    public function testASourceThatIgnoresTheCursorDoesNotLoop(): void
    {
        $source = new RepeatingAccountSource();
        $runner = new LifecycleRunner(new Lifecycle(), $source, $this->states, $this->notices, $this->eraser, $this->tokens, $this->clock);

        $report = $runner->run();

        self::assertSame(100, $report->examined);
        self::assertSame(2, $source->calls);
    }

    public function testAStateWhoseAccountIsGoneIsRemoved(): void
    {
        $this->states->save(new LifecycleState('gone', Stage::Warned, $this->clock->now()->modify('-31 days'), $this->clock->now()->modify('+29 days'), $this->clock->now()->modify('-1 day')));

        $report = $this->runner()->run();

        self::assertSame(1, $report->examined);
        self::assertSame(1, $report->count(Action::None));
        self::assertNull($this->states->find('gone'));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testAPolicyThatDeactivatesNeedsADeactivator(): void
    {
        $this->expectException(InvalidPolicy::class);
        $this->expectExceptionMessageIsOrContains('a policy that deactivates accounts needs a deactivator');
        new LifecycleRunner(new Lifecycle(new LifecyclePolicy(deactivateBefore: new DateInterval('P14D'))), $this->accounts, $this->states, $this->notices, $this->eraser, $this->tokens, $this->clock);
    }

    public function testTheAccountIsDeactivatedThenReactivatedBySigningIn(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner(new LifecyclePolicy(reminders: [], deactivateBefore: new DateInterval('P14D')), $this->deactivator);
        $runner->run();
        self::assertSame('2027-01-19T10:00:00+00:00', $this->notices->sent[0]->deactivateAt?->format(\DATE_ATOM));

        $this->clock->set('2027-01-19T10:00:00+00:00');
        self::assertSame(1, $runner->run()->count(Action::Deactivate));
        self::assertSame(['deactivate a'], $this->deactivator->calls);
        self::assertSame(Stage::Deactivated, $this->states->find('a')?->stage);
        self::assertEquals(new AccountDeactivated('a', $this->states->find('a')->eraseAt, $this->clock->now()), $this->dispatcher->events[1]);

        $this->clock->advance('+1 day');
        $this->accounts->markActive('a', $this->clock->now());
        $decision = $runner->process('a');

        self::assertSame(Action::Reactivate, $decision->action);
        self::assertSame(['deactivate a', 'reactivate a'], $this->deactivator->calls);
        self::assertNull($this->states->find('a'));
        self::assertEquals(new AccountReactivated('a', true, false, $this->clock->now()), $this->dispatcher->events[2]);
    }

    public function testARemindedDeactivatedAccountIsToldWhenItWasDeactivated(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner(new LifecyclePolicy(deactivateBefore: new DateInterval('P14D')), $this->deactivator);
        $runner->run();

        $this->clock->set('2027-01-21T08:00:00+00:00');
        $runner->run();
        $runner->run();

        $this->clock->set('2027-01-30T00:00:00+00:00');
        $runner->run();

        $last = $this->notices->sent[\count($this->notices->sent) - 1];
        self::assertSame(1, $last->reminder);
        self::assertSame('2027-01-21T08:00:00+00:00', $last->deactivateAt?->format(\DATE_ATOM));
    }

    public function testAnExemptionReactivatesAWarnedAccount(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->runner()->run();
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00', ['paying']));

        $decision = $this->runner(exemptions: (static fn () => yield new ExemptTags('service', 'paying'))())->process('a');

        self::assertSame(Action::Reactivate, $decision->action);
        self::assertNull($this->states->find('a'));
        self::assertSame([], $this->deactivator->calls);
        self::assertEquals(new AccountReactivated('a', false, false, $this->clock->now()), $this->dispatcher->events[1]);
    }

    public function testAnExemptAccountIsNeverWarned(): void
    {
        $this->accounts->add($this->account('svc', '2000-01-01T00:00:00', ['service']), $this->account('b', '2000-01-01T00:00:00'));

        $report = $this->runner(exemptions: [new ExemptTags('admin'), new ExemptTags('service')])->run();

        self::assertSame(1, $report->count(Action::None));
        self::assertSame(1, $report->count(Action::Warn));
        self::assertNull($this->states->find('svc'));
        self::assertNotNull($this->states->find('b'));
    }

    public function testThePurgeKeepsTheAccountOfAChildWhoseParentIsActive(): void
    {
        $this->accounts->add($this->account('parent', '2026-11-30T10:00:00'), $this->child('child', 'parent'));
        $runner = $this->runner(exemptions: [new SharedGuardianActivity($this->accounts, $this->clock)]);

        $report = $runner->run();

        self::assertSame(1, $report->examined);
        self::assertSame(1, $report->count(Action::None));
        self::assertNull($this->states->find('child'));

        $this->clock->advance('+60 days');
        $runner->run();

        self::assertSame([], $this->notices->sent);
        self::assertSame([], $this->eraser->erased);
        self::assertNotNull($this->accounts->find('child'));
    }

    public function testTheChildOfAPurgedParentIsWarnedWithTheFullNoticeThenErased(): void
    {
        $this->accounts->add($this->account('parent', '2026-11-30T10:00:00'), $this->child('child', 'parent'));
        $runner = $this->runner(exemptions: [new SharedGuardianActivity($this->accounts, $this->clock)]);
        $runner->run();

        // The parent's account goes by another way — a deletion request: the child's account loses its protection.
        $this->accounts->remove('parent');
        $this->clock->advance('+1 day');
        $report = $runner->run();

        self::assertSame(1, $report->count(Action::Warn));
        self::assertSame('child', $this->notices->sent[0]->accountId);
        self::assertSame('2027-02-03T10:00:00+00:00', $this->notices->sent[0]->eraseAt->format(\DATE_ATOM));
        self::assertSame([], $this->eraser->erased);

        $this->clock->advance('+60 days');
        $runner->run();

        self::assertSame([['child', EraseMode::Delete]], $this->eraser->erased);
    }

    public function testAParentAndAChildBothInactiveAreEachWarnedThenErased(): void
    {
        $this->accounts->add($this->parent('parent', '2020-01-01T00:00:00', 'child'), $this->child('child', 'parent'));
        $runner = $this->runner(exemptions: [new SharedGuardianActivity($this->accounts, $this->clock)]);

        self::assertSame(2, $runner->run()->count(Action::Warn));

        $this->clock->advance('+60 days');
        $report = $runner->run();

        self::assertSame(2, $report->count(Action::Erase));
        self::assertSame([['child', EraseMode::Delete], ['parent', EraseMode::Delete]], $this->eraser->erased);
    }

    public function testThePurgeKeepsTheAccountOfAParentWhoseChildIsActive(): void
    {
        $this->accounts->add($this->parent('parent', '2020-01-01T00:00:00', 'child'), $this->account('child', '2026-11-30T10:00:00'));
        $runner = $this->runner(exemptions: [new SharedGuardianActivity($this->accounts, $this->clock)]);

        self::assertSame(1, $runner->run()->count(Action::None));
        self::assertNull($this->states->find('parent'));

        $this->clock->advance('+60 days');
        $runner->run();

        self::assertSame([], $this->notices->sent);
        self::assertSame([], $this->eraser->erased);
    }

    public function testAWarnedParentIsReactivatedWhenItsChildComesBack(): void
    {
        // The warning already sent to the parent no longer decides: the child's activity keeps both accounts.
        $this->accounts->add($this->parent('parent', '2020-01-01T00:00:00', 'child'), $this->child('child', 'parent'));
        $runner = $this->runner(exemptions: [new SharedGuardianActivity($this->accounts, $this->clock)]);
        $runner->run();

        $this->clock->advance('+10 days');
        $this->accounts->markActive('child', $this->clock->now());
        self::assertSame(Action::Reactivate, $runner->process('child')->action);

        $this->clock->advance('+20 days');
        $report = $runner->run();

        self::assertSame(1, $report->count(Action::Reactivate));
        self::assertNull($this->states->find('parent'));

        $this->clock->advance('+60 days');
        $runner->run();

        self::assertSame([], $this->eraser->erased);
    }

    public function testAWarnedChildIsReactivatedWhenItsParentComesBack(): void
    {
        $this->accounts->add($this->account('parent', '2020-01-01T00:00:00'), $this->child('child', 'parent'));
        $runner = $this->runner(exemptions: [new SharedGuardianActivity($this->accounts, $this->clock)]);
        $runner->run();

        $this->clock->advance('+10 days');
        $this->accounts->markActive('parent', $this->clock->now());
        self::assertSame(Action::Reactivate, $runner->process('parent')->action);

        // The child's state waits for its next look, the first reminder, which the parent's return replaces.
        $this->clock->advance('+20 days');
        $report = $runner->run();

        self::assertSame(1, $report->count(Action::Reactivate));
        self::assertNull($this->states->find('child'));
        self::assertCount(2, $this->notices->sent);
    }

    public function testProcessingAnUnknownAccountDoesNothing(): void
    {
        $decision = $this->runner()->process('nobody');

        self::assertSame(Action::None, $decision->action);
        self::assertNull($decision->state);
        self::assertNull($decision->nextCheckAt);
    }

    public function testProcessingAnAccountWithNothingNewSavesNothing(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner();
        $runner->run();

        self::assertSame(Action::None, $runner->process('a')->action);
        self::assertSame(1, $this->states->find('a')?->revision);
    }

    public function testANextLookMovedByAPolicyChangeIsSaved(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->runner()->run();

        self::assertSame(Action::None, $this->runner(new LifecyclePolicy(reminders: []))->process('a')->action);
        self::assertSame(2, $this->states->find('a')?->revision);
        self::assertSame('2027-02-02T10:00:00+00:00', $this->states->find('a')->nextCheckAt->format(\DATE_ATOM));
    }

    public function testADeactivatedAccountCannotBeReactivatedWithoutADeactivator(): void
    {
        $this->accounts->add($this->account('a', '2026-12-04T00:00:00'));
        $this->states->save(new LifecycleState('a', Stage::Deactivated, $this->clock->now()->modify('-50 days'), $this->clock->now()->modify('+10 days'), $this->clock->now()->modify('+10 days'), deactivatedAt: $this->clock->now()->modify('-1 day')));

        $this->expectException(InvalidPolicy::class);
        $this->expectExceptionMessageIsOrContains('account "a" is deactivated and no deactivator can reactivate it');
        $this->runner()->process('a');
    }

    public function testTheKeepAliveLinkKeepsTheAccountOnce(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner();
        $runner->run();

        $token = $this->notices->sent[0]->keepAliveToken;

        $this->clock->advance('+1 day');
        self::assertTrue($runner->keepAlive($token));
        self::assertNull($this->states->find('a'));
        self::assertSame($this->clock->now(), $this->accounts->find('a')?->lastActivityAt);
        self::assertEquals(new AccountReactivated('a', false, true, $this->clock->now()), $this->dispatcher->events[1]);

        self::assertFalse($runner->keepAlive($token));
        self::assertCount(2, $this->dispatcher->events);
    }

    public function testTheKeepAliveLinkWorksPastTheErasureDateUntilTheErasure(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner(new LifecyclePolicy(deactivateBefore: new DateInterval('P14D')), $this->deactivator);
        $runner->run();

        $this->clock->set('2027-01-19T10:00:00+00:00');
        $runner->run();

        $this->clock->set('2027-02-03T00:00:00+00:00');
        self::assertTrue($runner->keepAlive($this->notices->sent[0]->keepAliveToken));
        self::assertSame(['deactivate a', 'reactivate a'], $this->deactivator->calls);
        self::assertEquals(new AccountReactivated('a', true, true, $this->clock->now()), $this->dispatcher->events[2]);
        self::assertSame(0, $runner->run()->count(Action::Erase));
    }

    public function testATokenOfAnEarlierWarningKeepsNothing(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $runner = $this->runner();
        $old = $this->tokens->issue('a', $this->clock->now()->modify('-1 second'));
        $runner->run();

        self::assertFalse($runner->keepAlive($old));
        self::assertNotNull($this->states->find('a'));
    }

    public function testAForeignTokenKeepsNothing(): void
    {
        $runner = $this->runner();

        self::assertFalse($runner->keepAlive('not-a-token'));
        self::assertFalse($runner->keepAlive($this->tokens->issue('nobody', $this->clock->now())));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testTheRunnerWorksWithoutADispatcher(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'), $this->account('b', '2020-01-01T00:00:00'));
        $policy = new LifecyclePolicy(reminders: [new DateInterval('P30D')], deactivateBefore: new DateInterval('P14D'));
        $runner = new LifecycleRunner(new Lifecycle($policy), $this->accounts, $this->states, $this->notices, $this->eraser, $this->tokens, $this->clock, $this->deactivator);

        self::assertSame(2, $runner->run()->count(Action::Warn));
        $this->clock->advance('+30 days');
        self::assertSame(2, $runner->run()->count(Action::Remind));
        $this->clock->advance('+16 days');
        self::assertSame(2, $runner->run()->count(Action::Deactivate));
        $this->accounts->markActive('a', $this->clock->now());
        self::assertSame(Action::Reactivate, $runner->process('a')->action);
        $this->clock->advance('+14 days');
        self::assertSame(1, $runner->run()->count(Action::Erase));
        self::assertSame([['b', EraseMode::Delete]], $this->eraser->erased);
        self::assertSame([], $this->dispatcher->events);
    }

    public function testAListenerThatFailsDoesNotMakeTheActionAFailure(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'), $this->account('b', '2020-01-01T00:00:00'));
        $policy = new LifecyclePolicy(reminders: [new DateInterval('P30D')], deactivateBefore: new DateInterval('P14D'));
        $dispatcher = new FailingDispatcher('a');
        $logger = new RecordingLogger();
        $runner = $this->announcing($dispatcher, $logger, $policy);

        foreach ([[Action::Warn, '+30 days'], [Action::Remind, '+16 days'], [Action::Deactivate, '+14 days'], [Action::Erase, '+1 day']] as [$action, $next]) {
            $report = $runner->run();

            self::assertSame(2, $report->count($action));
            self::assertFalse($report->hasFailures());
            self::assertTrue($report->hasUndelivered());
            self::assertSame(['a' => RuntimeException::class], $report->undelivered);
            $this->clock->advance($next);
        }

        self::assertSame([AccountWarned::class, ReminderSent::class, AccountDeactivated::class, AccountErased::class], array_map(get_class(...), $dispatcher->refused));
        self::assertSame(
            array_map(static fn (DomainEvent $event): array => ['error', 'A listener failed on an event of the account lifecycle; the action stands.', ['account' => 'a', 'event' => $event::class, 'error' => RuntimeException::class]], $dispatcher->refused),
            $logger->records,
        );
        self::assertFalse($runner->run()->hasUndelivered());
    }

    public function testARunWithoutALoggerStillReportsTheAccountWhoseReactivationNobodyTook(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->runner()->run();
        $this->clock->advance('+30 days');
        $this->accounts->markActive('a', $this->clock->now());

        $report = $this->announcing(new FailingDispatcher('a'), null)->run();

        self::assertSame(1, $report->count(Action::Reactivate));
        self::assertSame(['a' => RuntimeException::class], $report->undelivered);
    }

    public function testAKeptAccountIsKeptWhenAListenerFails(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->runner()->run();
        $logger = new RecordingLogger();

        self::assertTrue($this->announcing(new FailingDispatcher('a'), $logger)->keepAlive($this->notices->sent[0]->keepAliveToken));
        self::assertNull($this->states->find('a'));
        self::assertCount(1, $logger->records);
        self::assertStringNotContainsString('ann@example.org', serialize($logger->records));
    }

    public function testWithoutALoggerAFailedListenerReachesTheCallerOfKeepAlive(): void
    {
        $this->accounts->add($this->account('a', '2020-01-01T00:00:00'));
        $this->runner()->run();
        $runner = $this->announcing(new FailingDispatcher('a'), null);

        try {
            $runner->keepAlive($this->notices->sent[0]->keepAliveToken);
            self::fail('The exception of the listener was lost.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('No mailbox for ann@example.org.', $runtimeException->getMessage());
        }

        self::assertNull($this->states->find('a'));
    }

    public function testANoticeHidesItsTokenFromDumps(): void
    {
        $notice = new Notice(NoticeKind::Reminder, 'a', new DateTimeImmutable('@10'), null, EraseMode::Delete, 'secret-token', false, 1);

        self::assertSame([
            'kind' => NoticeKind::Reminder,
            'accountId' => 'a',
            'eraseAt' => $notice->eraseAt,
            'deactivateAt' => null,
            'eraseMode' => EraseMode::Delete,
            'keepAliveToken' => '*** hidden ***',
            'verifiedContact' => false,
            'reminder' => 1,
        ], $notice->__debugInfo());
    }

    private function announcing(FailingDispatcher $dispatcher, ?RecordingLogger $logger, ?LifecyclePolicy $policy = null): LifecycleRunner
    {
        return new LifecycleRunner(new Lifecycle($policy ?? new LifecyclePolicy()), $this->accounts, $this->states, $this->notices, $this->eraser, $this->tokens, $this->clock, $this->deactivator, dispatcher: $dispatcher, logger: $logger);
    }

    /**
     * @param iterable<ExemptionRuleInterface> $exemptions
     */
    private function runner(?LifecyclePolicy $policy = null, ?RecordingDeactivator $deactivator = null, iterable $exemptions = [], ?LifecycleStateStoreInterface $states = null, ?AccountSourceInterface $accounts = null): LifecycleRunner
    {
        return new LifecycleRunner(new Lifecycle($policy ?? new LifecyclePolicy()), $accounts ?? $this->accounts, $states ?? $this->states, $this->notices, $this->eraser, $this->tokens, $this->clock, $deactivator, $exemptions, $this->dispatcher);
    }

    /**
     * @param list<string> $tags
     */
    private function account(string $id, string $lastActivity, array $tags = [], bool $verified = true): AccountSnapshot
    {
        return new AccountSnapshot($id, new DateTimeImmutable($lastActivity.'+00:00'), $verified, tags: $tags);
    }

    private function child(string $id, string ...$guardians): AccountSnapshot
    {
        return new AccountSnapshot($id, new DateTimeImmutable('2020-01-01T00:00:00+00:00'), true, guardians: array_values($guardians));
    }

    private function parent(string $id, string $lastActivity, string ...$wards): AccountSnapshot
    {
        return new AccountSnapshot($id, new DateTimeImmutable($lastActivity.'+00:00'), true, wards: array_values($wards));
    }
}
