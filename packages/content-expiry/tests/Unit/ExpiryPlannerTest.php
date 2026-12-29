<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ContentExpiry\Event\ExpiryPlanned;
use Phil\ContentExpiry\Exception\AccessDenied;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\ExpiryPlanner;
use Phil\ContentExpiry\Internal\Announcer;
use Phil\ContentExpiry\Internal\Records;
use Phil\ContentExpiry\Record\ClosureReason;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ExpiryPlanner::class)]
#[CoversClass(Records::class)]
#[CoversClass(Announcer::class)]
#[CoversClass(ExpiryRecord::class)]
#[CoversClass(AccessDenied::class)]
#[CoversClass(ContentGone::class)]
final class ExpiryPlannerTest extends TestCase
{
    public function testAPublishedContentIsFollowedUnderTheRuleOfItsKind(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10, remindDaysBefore: 3, expiresAfterDays: 60, action: 'move', target: 'archives'));
        $record = $world->planner->track($world->online());

        self::assertEquals($record, $world->record());
        self::assertSame(['2027-03-01 12:00:00', '2027-03-08 12:00:00', '2027-03-11 12:00:00'], $world->delays());
        self::assertEquals(World::at('2027-04-30 12:00:00'), $record->expiresAt);
        self::assertSame(['move', 'archives'], [$record->action, $record->target]);
        self::assertSame(['page:1@en expire' => '2027-04-30 12:00:00 UTC'], $world->plans->planned);
        self::assertSame([], $world->announced->events);

        // Every publication after the first one leaves it as it is.
        $world->clock->modify('+5 days');
        self::assertEquals($record, $world->planner->track(World::page()));
        self::assertSame(1, $world->record()?->revision);
    }

    public function testAContentWithoutADelayIsFollowedOnce(): void
    {
        $world = new World();
        $page = $world->online();
        $world->planner->track($page);
        $world->clock->modify('+1 day');
        $world->planner->track($page);

        self::assertSame(['2027-03-01 12:00:00', null, null], $world->delays());
        self::assertSame(1, $world->record()?->revision);
        self::assertSame([], $world->plans->planned);
    }

    /**
     * A reminder as long as the verification would be sent at once, every time.
     */
    #[TestWith([14, 14, 1])]
    #[TestWith([14, 13, 1])]
    #[TestWith([14, 12, 2])]
    #[TestWith([1, 14, 1])]
    public function testAReminderComesAfterTheVerification(int $every, int $before, int $remindAfter): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: $every, remindDaysBefore: $before));
        $world->planner->track($world->online());

        self::assertEquals(World::at('2027-03-01 12:00:00')->modify('+'.$remindAfter.' days'), $world->record()?->remindAt);
        self::assertEquals(World::at('2027-03-01 12:00:00')->modify('+'.$every.' days'), $world->record()?->nextReviewAt);
    }

    public function testAContentOfflineWaitsForItsPublication(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10, expiresAfterDays: 60));

        self::assertSame(0, $world->planner->track($world->draft())->revision);
        self::assertNull($world->record());
        self::assertSame([], $world->plans->planned);
    }

    /**
     * A reviewer named before the first publication opened the record, and the life of the kind was never applied.
     */
    public function testAReviewerNamedBeforeThePublicationLosesNothing(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10, expiresAfterDays: 60));
        $world->reviews->assign('ada', $world->draft(), 'bob');
        self::assertSame([null, null, null], $world->delays());

        $world->clock->modify('+200 days');
        $record = $world->planner->track($world->online());

        self::assertSame('bob', $record->reviewer);
        self::assertSame('2027-09-27 12:00:00', $world->delays()[2]);
        self::assertEquals(World::at('2027-11-16 12:00:00'), $record->expiresAt);
    }

    public function testADateOfItsOwnIsKeptAtThePublication(): void
    {
        $world = new World(new ExpiryRule('page', expiresAfterDays: 60));
        $world->planner->expireAt('ada', $world->draft(), World::at('2027-12-24'));
        self::assertNull($world->record()?->trackedAt);

        $record = $world->planner->track($world->online());

        self::assertEquals(World::at('2027-12-24'), $record->expiresAt);
        self::assertEquals(World::at('2027-03-01 12:00:00'), $record->trackedAt);
        self::assertSame(['page:1@en expire' => '2027-12-24 00:00:00 UTC'], $world->plans->planned);
    }

    public function testAnExpiryTakenAwayDoesNotComeBack(): void
    {
        $world = new World(new ExpiryRule('page', expiresAfterDays: 60));
        $page = $world->online();
        $world->planner->track($page);
        $world->planner->keep('ada', $page);

        $record = $world->planner->track($page);

        self::assertNull($record->expiresAt);
        self::assertSame([], $world->plans->planned);
    }

    public function testAVerificationLeftOutOfflineIsDatedAgain(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10, expiresAfterDays: 60));
        $page = $world->online();
        $record = $world->planner->track($page);
        $world->store->save($record->expiring(null, null, null)->dueForReview(null, null));
        $world->clock->modify('+20 days');

        $world->planner->track($page);

        // Counted from the day it was first followed: it is overdue.
        self::assertSame(['2027-03-01 12:00:00', '2027-03-02 12:00:00', '2027-03-11 12:00:00'], $world->delays());
        self::assertNull($world->record()?->expiresAt);
    }

    public function testAnExpiredContentIsNotAskedToBeVerified(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $page = $world->online();
        $record = $world->store->save(new ExpiryRecord($page, World::at('2027-01-01'), expiresAt: World::at('2027-02-01'), action: 'mark', expiredAt: World::at('2027-02-01')));

        self::assertEquals($record, $world->planner->track($page));
    }

    /**
     * A content back from the trash loses the date that would hide it, and its record says so until someone has read it.
     */
    public function testAContentThatIsBackLosesItsExpiry(): void
    {
        $world = new World(new ExpiryRule('page', expiresAfterDays: 60));
        $page = $world->online();
        $record = new ExpiryRecord($page, World::at('2027-01-01'), expiresAt: World::at('2027-02-01'), action: 'unpublish', target: 'archives', expiredAt: World::at('2027-02-01'), blockedReason: 'Refused.');
        $world->store->save($record->closed(World::at('2027-02-02'), ClosureReason::ContentDeleted));

        $back = $world->planner->track($page);

        self::assertEquals($back, $world->record());
        self::assertFalse($back->isClosed());
        self::assertSame([null, null, null, null, null, null], [$back->closure, $back->expiresAt, $back->action, $back->target, $back->expiredAt, $back->blockedReason]);
        self::assertEquals(World::at('2027-02-01'), $back->removedExpiresAt);
        self::assertTrue($world->visibility->isVisible($page));
        self::assertNull($world->planner->keep('ada', $page)->removedExpiresAt);
        self::assertSame($world->record(), $world->planner->keep('ada', $page));
        self::assertNull($world->planner->expireAt('ada', $page, World::at('2027-04-01'))->removedExpiresAt);
    }

    /**
     * Without this, the daily run would publish it again after someone took it offline.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testAPublicationEndsTheEmbargo(bool $isFollowed): void
    {
        $world = new World();
        $page = $world->online();
        $world->store->save(new ExpiryRecord($page, $isFollowed ? World::at('2027-01-01') : null, visibleFrom: World::at('2027-03-01 12:00:00')));

        self::assertNull($world->planner->track($page)->visibleFrom);
        self::assertNull($world->record()?->visibleFrom);
        self::assertNotNull($world->record()?->trackedAt);
    }

    #[TestWith([true, '2027-03-01 12:00:01'])]
    #[TestWith([false, '2027-03-01 12:00:00'])]
    public function testAnEmbargoNotHonouredYetStays(bool $isOnline, string $visibleFrom): void
    {
        $world = new World();
        $page = $isOnline ? $world->online() : $world->draft();
        $record = $world->store->save(new ExpiryRecord($page, World::at('2027-01-01'), visibleFrom: World::at($visibleFrom)));

        self::assertSame($record, $world->planner->track($page));
        self::assertSame($record, $world->record());
    }

    public function testTheEmbargoOfAContentThatIsBackCanBeLifted(): void
    {
        $world = new World();
        $page = $world->draft();
        $world->store->save(new ExpiryRecord($page, visibleFrom: World::at('2027-04-01'))->closed(World::at('2027-02-02'), ClosureReason::ContentDeleted));

        self::assertGreaterThan(0, $world->planner->track($page)->revision);
        self::assertTrue($world->record()?->isClosed());
        $world->planner->liftEmbargo('ada', $page);

        self::assertTrue($world->visibility->isVisible($page));
        self::assertFalse($world->record()->isClosed());
    }

    public function testARuleWhoseActionIsNotOfferedFollowsNothing(): void
    {
        $world = new World(new ExpiryRule('page', expiresAfterDays: 60, action: 'archive'));

        try {
            $world->planner->track($world->online());
            self::fail('The action is not offered.');
        } catch (InvalidExpiry $invalidExpiry) {
            self::assertSame('The application offers no such action at an expiry date.', $invalidExpiry->getMessage());
            self::assertNull($world->record());
        }
    }

    public function testAScheduleThatRefusesLeavesNoDate(): void
    {
        $world = new World(new ExpiryRule('page', expiresAfterDays: 60));
        $world->plans->refuses = true;

        $page = $world->draft();
        $acts = [
            static fn (): ExpiryRecord => $world->planner->embargo('ada', $page, World::at('2027-04-01')),
            static fn (): ExpiryRecord => $world->planner->expireAt('ada', $page, World::at('2027-04-01')),
            static fn (): ExpiryRecord => $world->planner->track($world->online()),
        ];

        foreach ($acts as $act) {
            try {
                $act();
                self::fail('The schedule refuses.');
            } catch (ActionRefused $actionRefused) {
                self::assertSame('It is in a batch.', $actionRefused->getMessage());
            }
        }

        self::assertNull($world->record());
        self::assertSame([], $world->announced->events);
    }

    public function testAnEmbargoIsPlannedAndLifted(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 180));
        $page = $world->draft();
        $record = $world->planner->embargo('ada', $page, new DateTimeImmutable('2027-04-01 06:00:00.9', new DateTimeZone('America/Toronto')));

        self::assertEquals(World::at('2027-04-01 10:00:00'), $record->visibleFrom);
        self::assertEquals($record, $world->record());
        self::assertSame([null, null, null], $world->delays());
        self::assertSame(['page:1@en publish' => '2027-04-01 10:00:00 UTC'], $world->plans->planned);
        self::assertEquals([new ExpiryPlanned($page, 'ada', World::at('2027-04-01 10:00:00'), null, null)], $world->announced->flush());

        $world->planner->expireAt('ada', $page, World::at('2027-04-01 10:00:01'), 'mark');
        self::assertEquals([new ExpiryPlanned($page, 'ada', World::at('2027-04-01 10:00:00'), World::at('2027-04-01 10:00:01'), 'mark')], $world->announced->flush());
        $lifted = $world->planner->liftEmbargo('ada', $page);

        self::assertNull($lifted->visibleFrom);
        self::assertSame(['page:1@en expire' => '2027-04-01 10:00:01 UTC'], $world->plans->planned);
        self::assertCount(1, $world->announced->flush());

        // Nothing to lift, nothing to write.
        self::assertEquals($lifted, $world->planner->liftEmbargo('ada', $page));
        self::assertSame([], $world->announced->events);
    }

    public function testAnEmbargoIsForWhatIsWrittenAndNotOnline(): void
    {
        $world = new World();
        $at = World::at('2027-04-01');

        $this->assertRefused('A content already online cannot be put under embargo: take it offline first.', static fn (): ExpiryRecord => $world->planner->embargo('ada', $world->online(), $at));
        $this->assertRefused('The content is not written in this language.', static fn (): ExpiryRecord => $world->planner->embargo('ada', World::page('fr'), $at));
        $this->assertRefused('The content is not written in this language.', static fn (): ExpiryRecord => $world->planner->expireAt('ada', World::page('fr'), $at));
    }

    public function testADateIsInTheFutureWithinAHundredYears(): void
    {
        $world = new World();
        $world->clock->modify('2027-03-01 12:00:00 UTC');

        $page = $world->draft();
        $limit = World::at('2027-03-01 12:00:00')->modify('+36500 days');

        foreach ([World::at('2027-02-28'), World::at('2027-03-01 12:00:00'), $limit->modify('+1 second')] as $at) {
            $this->assertRefused('A date is in the future, within a hundred years.', static fn (): ExpiryRecord => $world->planner->embargo('ada', $page, $at));
            $this->assertRefused('A date is in the future, within a hundred years.', static fn (): ExpiryRecord => $world->planner->expireAt('ada', $page, $at));
        }

        self::assertEquals(World::at('2027-03-01 12:00:01'), $world->planner->embargo('ada', $page, World::at('2027-03-01 12:00:01'))->visibleFrom);
        self::assertEquals($limit, $world->planner->expireAt('ada', $page, $limit)->expiresAt);
    }

    public function testAnEmbargoEndsBeforeTheExpiry(): void
    {
        $world = new World();
        $page = $world->draft();
        $world->planner->expireAt('ada', $page, World::at('2027-04-01'));

        foreach (['2027-04-01 00:00:00', '2027-04-01 00:00:01'] as $until) {
            $this->assertRefused('An embargo ends before the content expires.', static fn (): ExpiryRecord => $world->planner->embargo('ada', $page, World::at($until)));
        }

        $world->planner->embargo('ada', $page, World::at('2027-03-31 23:59:59'));

        foreach (['2027-03-31 23:59:58', '2027-03-31 23:59:59'] as $at) {
            $this->assertRefused('A content expires after the end of its embargo.', static fn (): ExpiryRecord => $world->planner->expireAt('ada', $page, World::at($at)));
        }

        self::assertEquals(World::at('2027-04-01'), $world->planner->expireAt('ada', $page, World::at('2027-04-01'))->expiresAt);
    }

    /**
     * The target of a rule goes with the action of the rule, never with another one.
     *
     * @param array{string|null, string|null} $given
     * @param array{string, string|null}      $kept
     */
    #[TestWith([[null, null], ['move', 'archives']])]
    #[TestWith([['move', null], ['move', 'archives']])]
    #[TestWith([['move', 'old'], ['move', 'old']])]
    #[TestWith([['unpublish', null], ['unpublish', null]])]
    public function testAnExpiryTakesTheActionOfItsKind(array $given, array $kept): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10, action: 'move', target: 'archives'));
        $record = $world->planner->expireAt('ada', $world->online(), World::at('2027-04-01'), ...$given);

        self::assertSame($kept, [$record->action, $record->target]);
        self::assertSame(['2027-03-01 12:00:00', '2027-03-02 12:00:00', '2027-03-11 12:00:00'], $world->delays());
        self::assertSame(['page:1@en expire' => '2027-04-01 00:00:00 UTC'], $world->plans->planned);
    }

    public function testAnExpiryRefusesWhatItCannotDo(): void
    {
        $world = new World();
        $page = $world->online();

        $this->assertRefused('The application offers no such action at an expiry date.', static fn (): ExpiryRecord => $world->planner->expireAt('ada', $page, World::at('2027-04-01'), 'archive'));
        $this->assertRefused('A target is 1 to 191 bytes of printable UTF-8.', static fn (): ExpiryRecord => $world->planner->expireAt('ada', $page, World::at('2027-04-01'), 'move', ''));
        self::assertNull($world->record());
    }

    public function testAContentIsKept(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $page = $world->online();
        self::assertSame(0, $world->planner->keep('ada', $page)->revision);
        self::assertSame([], $world->announced->events);

        $world->store->save(new ExpiryRecord($page, visibleFrom: World::at('2027-02-01'), expiresAt: World::at('2027-03-01'), action: 'unpublish', target: 'x', expiredAt: World::at('2027-03-01'), blockedReason: 'Refused.'));
        $world->plans->planned = ['page:1@en expire' => '', 'page:1@en publish' => ''];

        $kept = $world->planner->keep('ada', $page);

        self::assertSame([null, null, null, null, null], [$kept->expiresAt, $kept->action, $kept->target, $kept->expiredAt, $kept->blockedReason]);
        // Its verification starts over.
        self::assertSame(['2027-03-01 12:00:00', '2027-03-02 12:00:00', '2027-03-11 12:00:00'], $world->delays());
        self::assertSame(['page:1@en publish' => ''], $world->plans->planned);
        self::assertEquals([new ExpiryPlanned($page, 'ada', World::at('2027-02-01'), null, null)], $world->announced->events);
    }

    public function testTheRightIsAskedBeforeAnythingIsRead(): void
    {
        $world = new World();
        $page = World::page();
        $at = World::at('2027-04-01');
        $acts = [
            'embargo' => static fn (string $actor): ExpiryRecord => $world->planner->embargo($actor, $page, $at),
            'lift_embargo' => static fn (string $actor): ExpiryRecord => $world->planner->liftEmbargo($actor, $page),
            'expire' => static fn (string $actor): ExpiryRecord => $world->planner->expireAt($actor, $page, $at),
            'keep' => static fn (string $actor): ExpiryRecord => $world->planner->keep($actor, $page),
        ];

        foreach ($acts as $operation => $act) {
            foreach (['eve', 'bob'] as $actor) {
                try {
                    $act($actor);
                    self::fail($actor.' may not plan.');
                } catch (AccessDenied $accessDenied) {
                    self::assertSame('Not allowed to '.$operation.' page:1@en.', $accessDenied->getMessage());
                }
            }

            try {
                $act('ada');
                self::fail('The content is gone.');
            } catch (ContentGone $contentGone) {
                self::assertSame('Content deleted: page:1@en no longer exists.', $contentGone->getMessage());
            }

            $this->assertRefused('A person is a stable identifier of 1 to 128 letters, digits, ".", "_", ":" or "-", never an email address.', static fn (): ExpiryRecord => $act('ada@example.org'));
        }
    }

    /**
     * The date is set: an error page would have the person set it again.
     */
    public function testAListenerThatFailsUndoesNothing(): void
    {
        $world = new World();
        $world->announced->fails = true;

        $page = $world->draft();

        $record = $world->planner->embargo('ada', $page, World::at('2027-04-01'));

        self::assertEquals($record, $world->record());
        self::assertCount(1, $world->logged->lines);
        [$level, $message, $context] = $world->logged->lines[0];
        self::assertSame(['error', 'A listener of content expiry failed; what it was told of is done.', ExpiryPlanned::class], [$level, $message, $context['event'] ?? null]);
        self::assertInstanceOf(RuntimeException::class, $context['exception'] ?? null);

        // Without a logger, it is silent.
        $planner = new ExpiryPlanner($world->store, $world->site, $world->plans, $world->rights, $world->rules, $world->actions, $world->clock, $world->announced);
        self::assertNull($planner->liftEmbargo('ada', $page)->visibleFrom);
    }

    /**
     * The application is asked about the very action and target that will be applied, those of the kind included.
     */
    public function testTheRightIsAskedForWhatIsPlanned(): void
    {
        $world = new World(new ExpiryRule('page', action: 'move', target: 'archives'));
        $page = $world->draft();
        $at = World::at('2027-04-01');

        $world->reviews->assign('bob', $page, 'bob');
        $world->planner->embargo('ada', $page, World::at('2027-03-15'));
        $world->planner->liftEmbargo('ada', $page);
        $world->planner->expireAt('ada', $page, $at);
        $world->planner->expireAt('ada', $page, World::at('2027-05-01'));
        $world->planner->expireAt('ada', $page, $at, 'move', 'news');
        $world->planner->expireAt('ada', $page, $at, 'unpublish');
        $world->planner->keep('ada', $page);

        self::assertSame([
            'assign en',
            'embargo en',
            'lift_embargo en',
            'expire en move archives',
            'expire en move archives',
            'expire en move news', 'keep en move archives',
            'expire en unpublish', 'keep en move news',
            'keep en unpublish',
        ], $world->rights->asked);
    }

    #[TestWith(['expire en unpublish'])]
    #[TestWith(['keep en move archives'])]
    public function testAnActionTheyMayNotSetOrReplaceStaysAsItIs(string $refused): void
    {
        $world = new World();
        $page = $world->online();
        $before = $world->planner->expireAt('ada', $page, World::at('2027-04-01'), 'move', 'archives');
        $world->rights->refused = [$refused];

        try {
            $world->planner->expireAt('ada', $page, World::at('2027-05-01'), 'unpublish');
            self::fail('The action was replaced.');
        } catch (AccessDenied) {
            self::assertEquals($before, $world->record());
        }
    }

    /**
     * @param callable(): mixed $act
     */
    private function assertRefused(string $reason, callable $act): void
    {
        try {
            $act();
        } catch (InvalidExpiry $invalidExpiry) {
            self::assertSame($reason, $invalidExpiry->getMessage());

            return;
        }

        self::fail('Accepted: '.$reason);
    }
}
