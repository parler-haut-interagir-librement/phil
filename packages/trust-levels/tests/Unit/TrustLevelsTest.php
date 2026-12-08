<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\ChangeReason;
use Phil\TrustLevels\Event\TrustLevelChanged;
use Phil\TrustLevels\Exception\InvalidTrustLevel;
use Phil\TrustLevels\Exception\PrivilegeMissing;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Level;
use Phil\TrustLevels\Pin;
use Phil\TrustLevels\PinKind;
use Phil\TrustLevels\Requirement;
use Phil\TrustLevels\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\TrustLevels\TrustChange;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevels\TrustState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TrustLevels::class)]
#[CoversClass(TrustChange::class)]
#[CoversClass(ChangeReason::class)]
#[CoversClass(TrustLevelChanged::class)]
#[CoversClass(InMemoryTrustStore::class)]
#[CoversClass(PrivilegeMissing::class)]
final class TrustLevelsTest extends TestCase
{
    private MockClock $clock;

    private InMemoryTrustStore $store;

    private RecordingDispatcher $events;

    private TrustLadder $ladder;

    private TrustLevels $trust;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-01 10:00:00 UTC');
        $this->store = new InMemoryTrustStore();
        $this->events = new RecordingDispatcher();
        $this->ladder = new TrustLadder(
            [
                new Level('newcomer'),
                new Level('basic', [Requirement::atLeast('posts', 1)], []),
                new Level('member', [Requirement::atLeast('posts', 10), Requirement::atMost('reports', 0)], [Requirement::atMost('reports', 2)]),
                new Level('regular', [Requirement::atLeast('recent', 20)], [Requirement::atLeast('recent', 15)], grace: new DateInterval('P5D')),
                new Level('leader', manual: true),
            ],
            ['post_links' => 'basic', 'create_group' => 'member', 'hide_content' => 'regular', 'pseudonym' => 'regular'],
            new DateInterval('P3D'),
            new DateInterval('P10D'),
        );
        $this->trust = new TrustLevels($this->ladder, $this->store, $this->clock, $this->events);
    }

    public function testAMemberNeverSeenStandsAtTheEntryLevel(): void
    {
        $state = $this->trust->stateOf('member-1');

        self::assertSame($this->ladder, $this->trust->ladder());
        self::assertSame('member-1', $state->member);
        self::assertSame('newcomer', $state->level);
        self::assertSame('2026-12-01 10:00:00', $state->since->format('Y-m-d H:i:s'));
        self::assertNull($state->pin);
        self::assertSame('newcomer', $this->trust->levelOf('member-1'));
        self::assertFalse($this->trust->allows('member-1', 'post_links'));
        self::assertNull($this->store->find('member-1'));
    }

    public function testTheActivityClimbsSeveralLevelsAtOnce(): void
    {
        $change = $this->trust->evaluate('member-1', $this->activity(posts: 12));

        self::assertNotNull($change);
        self::assertSame('member-1', $change->member);
        self::assertSame('newcomer', $change->from);
        self::assertSame('member', $change->to);
        self::assertTrue($change->upward);
        self::assertSame(ChangeReason::Promoted, $change->reason);
        self::assertSame(['post_links', 'create_group'], $change->unlocked);
        self::assertSame([], $change->lost);
        self::assertSame('2026-12-01 10:00:00', $change->at->format('Y-m-d H:i:s'));
        self::assertNull($change->note);
        self::assertEquals([new TrustLevelChanged($change)], $this->events->events);
        self::assertTrue($this->trust->allows('member-1', 'create_group'));

        $state = $this->store->find('member-1');
        self::assertNotNull($state);
        self::assertSame('member', $state->level);
        self::assertSame('2026-12-01 10:00:00', $state->since->format('Y-m-d H:i:s'));
        self::assertNull($state->failingSince);
    }

    public function testNothingChangesNothingIsSaved(): void
    {
        self::assertNull($this->trust->evaluate('member-1', $this->activity()));
        self::assertNull($this->store->find('member-1'));
        self::assertSame([], $this->events->events);
    }

    public function testTheClimbStopsUnderAManualLevel(): void
    {
        $change = $this->trust->evaluate('member-1', $this->activity(posts: 100, recent: 100));

        self::assertSame('regular', $change?->to);
        self::assertSame(['post_links', 'create_group', 'hide_content', 'pseudonym'], $change->unlocked);
    }

    public function testAMarginKeepsALevelNearItsThreshold(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 20));

        self::assertNull($this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 15)));
        self::assertNull($this->store->find('member-1')?->failingSince);
        self::assertSame('regular', $this->trust->levelOf('member-1'));
    }

    public function testALevelNoLongerKeptIsLostAfterItsGrace(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 20));
        $this->clock->modify('+1 day');

        self::assertNull($this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 14)));
        $state = $this->store->find('member-1');
        self::assertSame('regular', $state?->level);
        self::assertSame('2026-12-02 10:00:00', $state->failingSince?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-01 10:00:00', $state->since->format('Y-m-d H:i:s'));

        $this->clock->modify('+4 days 23 hours 59 minutes 59 seconds');
        self::assertNull($this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 14)));
        self::assertSame('2026-12-02 10:00:00', $this->store->find('member-1')?->failingSince?->format('Y-m-d H:i:s'));

        $this->clock->modify('+1 second');
        $change = $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 14));

        self::assertSame('member', $change?->to);
        self::assertFalse($change->upward);
        self::assertSame(ChangeReason::Demoted, $change->reason);
        self::assertSame([], $change->unlocked);
        self::assertSame(['hide_content', 'pseudonym'], $change->lost);
        self::assertNull($this->store->find('member-1')?->failingSince);
        self::assertSame('2026-12-07 10:00:00', $this->store->find('member-1')?->since->format('Y-m-d H:i:s'));
    }

    public function testTheGraceStartsAgainWhenTheLevelIsKeptAgain(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 20));
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 14));

        $this->clock->modify('+4 days');

        self::assertNull($this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 15)));
        self::assertNull($this->store->find('member-1')?->failingSince);

        $this->clock->modify('+1 day');
        self::assertNull($this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 14)));
        self::assertSame('2026-12-06 10:00:00', $this->store->find('member-1')?->failingSince?->format('Y-m-d H:i:s'));
    }

    public function testALevelFallsToTheHighestLevelStillKept(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 20));
        $this->trust->evaluate('member-1', $this->activity(posts: 10, reports: 3));

        $this->clock->modify('+5 days');

        $change = $this->trust->evaluate('member-1', $this->activity(posts: 10, reports: 3));

        self::assertSame('basic', $change?->to);
        self::assertSame(['create_group', 'hide_content', 'pseudonym'], $change->lost);
    }

    public function testTheLadderGraceAppliesToALevelWithoutItsOwn(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 10));
        $this->trust->evaluate('member-1', $this->activity(posts: 10, reports: 3));

        $this->clock->modify('+9 days');
        self::assertNull($this->trust->evaluate('member-1', $this->activity(posts: 10, reports: 3)));

        $this->clock->modify('+1 day');
        self::assertSame('basic', $this->trust->evaluate('member-1', $this->activity(posts: 11, reports: 3))?->to);
    }

    public function testAPromotionEndsTheGrace(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 10));
        $this->trust->evaluate('member-1', $this->activity(posts: 10, reports: 3));

        $change = $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 20));

        self::assertSame('regular', $change?->to);
        self::assertNull($this->store->find('member-1')?->failingSince);
    }

    public function testAGrantIsAFloor(): void
    {
        $change = $this->trust->grant('member-1', 'leader', 'moderator-1', 'Runs the study group');

        self::assertSame('leader', $change?->to);
        self::assertSame(ChangeReason::Granted, $change->reason);
        self::assertSame('Runs the study group', $change->note);
        self::assertTrue($change->upward);
        self::assertCount(1, $this->events->events);
        self::assertTrue($this->trust->allows('member-1', 'hide_content'));

        $pin = $this->store->find('member-1')?->pin;
        self::assertSame(PinKind::Granted, $pin?->kind);
        self::assertSame('leader', $pin->level);
        self::assertSame('moderator-1', $pin->by);

        $this->clock->modify('+1 year');
        self::assertNull($this->trust->evaluate('member-1', $this->activity()));
        self::assertSame('leader', $this->trust->levelOf('member-1'));
        self::assertNull($this->store->find('member-1')?->failingSince);
    }

    public function testAGrantUnderTheLevelKeepsTheLevelAndHoldsTheFloor(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 20));
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 14));

        $failing = $this->store->find('member-1')?->failingSince;

        self::assertNull($this->trust->grant('member-1', 'member', 'moderator-1', 'Mentor'));
        self::assertSame('regular', $this->trust->levelOf('member-1'));
        self::assertSame($failing, $this->store->find('member-1')?->failingSince);
        self::assertSame(PinKind::Granted, $this->store->find('member-1')?->pin?->kind);

        $this->clock->modify('+5 days');
        self::assertSame('member', $this->trust->evaluate('member-1', $this->activity(reports: 9))?->to);

        $this->clock->modify('+1 year');
        self::assertNull($this->trust->evaluate('member-1', $this->activity(reports: 9)));
        self::assertNull($this->store->find('member-1')?->failingSince);
    }

    public function testARestrictionIsACeiling(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 20));
        $this->trust->evaluate('member-1', $this->activity(posts: 10, recent: 14));

        $change = $this->trust->restrict('member-1', 'basic', 'moderator-1', 'Spam in three courses');

        self::assertSame('basic', $change?->to);
        self::assertFalse($change->upward);
        self::assertSame(ChangeReason::Restricted, $change->reason);
        self::assertSame(['create_group', 'hide_content', 'pseudonym'], $change->lost);
        self::assertSame('Spam in three courses', $change->note);
        self::assertNull($this->store->find('member-1')?->failingSince);
        self::assertNull($this->trust->evaluate('member-1', $this->activity(posts: 100, recent: 100)));
        self::assertSame('basic', $this->trust->levelOf('member-1'));
    }

    public function testARestrictionAboveTheLevelLetsTheActivityClimbUpToIt(): void
    {
        self::assertNull($this->trust->restrict('member-1', 'member', 'moderator-1', 'Watched'));
        self::assertSame(PinKind::Restricted, $this->store->find('member-1')?->pin?->kind);

        self::assertSame('member', $this->trust->evaluate('member-1', $this->activity(posts: 100, recent: 100))?->to);
    }

    public function testAReleaseLetsTheActivityDecideAtOnce(): void
    {
        $this->trust->grant('member-1', 'leader', 'moderator-1', 'Runs the study group');

        $change = $this->trust->release('member-1', 'Stepped down', $this->activity(posts: 10, reports: 1));

        self::assertSame('member', $change?->to);
        self::assertSame(ChangeReason::Released, $change->reason);
        self::assertSame('Stepped down', $change->note);
        self::assertFalse($change->upward);
        self::assertNull($this->store->find('member-1')?->pin);

        $this->trust->restrict('member-1', 'newcomer', 'moderator-1', 'Spam');
        $change = $this->trust->release('member-1', 'Appeal accepted', $this->activity(posts: 10, reports: 0));
        self::assertSame('member', $change?->to);
        self::assertTrue($change->upward);
    }

    public function testAReleaseWithoutChangeStillLiftsThePin(): void
    {
        $this->trust->restrict('member-1', 'basic', 'moderator-1', 'Watched');

        self::assertNull($this->trust->release('member-1', 'Over', $this->activity()));
        $state = $this->store->find('member-1');
        self::assertNotNull($state);
        self::assertNull($state->pin);
        self::assertSame('newcomer', $state->level);
    }

    public function testAReleaseWithoutPinOrChangeSavesNothing(): void
    {
        self::assertNull($this->trust->release('member-1', 'Nothing', $this->activity()));
        self::assertNull($this->store->find('member-1'));
    }

    public function testAManualLevelWithoutItsGrantFallsAtOnce(): void
    {
        $at = new DateTimeImmutable('2026-11-01 UTC');
        $this->store->save(new TrustState('member-1', 'leader', $at, null, new Pin(PinKind::Granted, 'elder', 'moderator-1', 'Old', $at)));

        $state = $this->trust->stateOf('member-1');
        self::assertNull($state->pin);
        self::assertSame('leader', $state->level);
        self::assertSame($at, $state->since);

        self::assertSame('basic', $this->trust->evaluate('member-1', $this->activity(posts: 1, reports: 5))?->to);
    }

    public function testALevelTheLadderNoLongerHasIsTheEntryLevel(): void
    {
        $at = new DateTimeImmutable('2026-11-01 UTC');
        $this->store->save(new TrustState('member-1', 'elder', $at, $at));

        $state = $this->trust->stateOf('member-1');

        self::assertSame('newcomer', $state->level);
        self::assertSame($at, $state->since);
        self::assertNull($state->failingSince);
    }

    public function testRequireNamesTheLevelThatOpensThePrivilege(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 1));
        $this->trust->require('member-1', 'post_links');

        try {
            $this->trust->require('member-1', 'create_group');
            self::fail('The privilege is missing.');
        } catch (PrivilegeMissing $privilegeMissing) {
            self::assertSame('The privilege "create_group" opens at the level "member".', $privilegeMissing->getMessage());
        }

        $this->expectException(PrivilegeMissing::class);
        $this->expectExceptionMessageIsOrContains('The privilege "unknown" opens at the level "none".');
        $this->trust->require('member-1', 'unknown');
    }

    public function testANewcomerIsShownAsNewForThePeriod(): void
    {
        self::assertTrue($this->trust->isNewcomer(new DateTimeImmutable('2026-11-28 10:00:01 UTC')));
        self::assertFalse($this->trust->isNewcomer(new DateTimeImmutable('2026-11-28 10:00:00 UTC')));
        self::assertFalse($this->trust->isNewcomer(new DateTimeImmutable('2026-11-01 UTC')));
    }

    public function testTheHandsAreChecked(): void
    {
        $refusals = 0;

        foreach ([
            fn (): mixed => $this->trust->grant('member-1', 'elder', 'moderator-1', 'Why'),
            fn (): mixed => $this->trust->restrict('member-1', 'basic', '', 'Why'),
            fn (): mixed => $this->trust->restrict('member-1', 'basic', 'moderator-1', ''),
            fn (): mixed => $this->trust->release('member-1', '', $this->activity()),
            fn (): mixed => $this->trust->stateOf('ada@example.org'),
        ] as $call) {
            try {
                $call();
            } catch (InvalidTrustLevel) {
                ++$refusals;
            }
        }

        self::assertSame(5, $refusals);
        self::assertNull($this->store->find('member-1'));
    }

    public function testTheEntryLevelIsNeverLost(): void
    {
        $trust = new TrustLevels(
            new TrustLadder([new Level('newcomer', [], [Requirement::atLeast('posts', 1)]), new Level('member', [Requirement::atLeast('posts', 5)])]),
            $this->store,
            $this->clock,
        );

        self::assertNull($trust->evaluate('member-1', $this->activity()));
        self::assertNull($this->store->find('member-1'));

        $trust->evaluate('member-1', $this->activity(posts: 5));
        $trust->evaluate('member-1', $this->activity());

        $this->clock->modify('+30 days');
        self::assertSame('newcomer', $trust->evaluate('member-1', $this->activity())?->to);
    }

    public function testAPromotionListsOnlyWhatItUnlocksAsAList(): void
    {
        $this->trust->evaluate('member-1', $this->activity(posts: 1));
        $change = $this->trust->evaluate('member-1', $this->activity(posts: 10));

        self::assertSame('member', $change?->to);
        self::assertSame(['create_group'], $change->unlocked);
        self::assertSame([], $change->lost);
    }

    public function testAHandPinToALevelTheLadderDoesNotHaveIsRefusedAsSuch(): void
    {
        foreach ([
            fn (): ?TrustChange => $this->trust->grant('member-1', 'Elder 1', 'moderator-1', 'Why not'),
            fn (): ?TrustChange => $this->trust->restrict('member-1', 'Elder 1', 'moderator-1', 'Why not'),
        ] as $pin) {
            try {
                $pin();
                self::fail('An unknown level is refused.');
            } catch (InvalidTrustLevel $refused) {
                self::assertSame('The ladder has no level "Elder 1".', $refused->getMessage());
            }
        }
    }

    public function testTheEventsAreOptional(): void
    {
        $trust = new TrustLevels($this->ladder, $this->store, $this->clock);

        self::assertSame('basic', $trust->evaluate('member-1', $this->activity(posts: 1))?->to);
        self::assertSame([], $this->events->events);
    }

    private function activity(int $posts = 0, int $reports = 0, int $recent = 0): Activity
    {
        return new Activity(new DateTimeImmutable('2026-10-01 UTC'), ['posts' => $posts, 'reports' => $reports, 'recent' => $recent]);
    }
}
