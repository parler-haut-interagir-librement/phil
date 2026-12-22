<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Unit;

use DateTimeImmutable;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\Event\RestrictionAdded;
use Phil\UserBlocks\Event\RestrictionLifted;
use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\Exception\RestrictionLimitReached;
use Phil\UserBlocks\Exception\SelfRestrictionRefused;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\HiddenBecause;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocks\Tests\Unit\Fixture\CountingStore;
use Phil\UserBlocks\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

#[CoversClass(UserBlocks::class)]
#[CoversClass(RestrictionAdded::class)]
#[CoversClass(RestrictionLifted::class)]
#[CoversClass(SelfRestrictionRefused::class)]
#[CoversClass(RestrictionLimitReached::class)]
#[CoversClass(InvalidUserBlock::class)]
final class UserBlocksTest extends TestCase
{
    private MockClock $clock;

    private InMemoryUserBlocksStore $store;

    private RecordingDispatcher $events;

    private UserBlocks $blocks;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-02 10:00:00', 'UTC');
        $this->store = new InMemoryUserBlocksStore();
        $this->events = new RecordingDispatcher();
        $this->blocks = new UserBlocks($this->store, $this->clock, $this->events);
    }

    public function testEachGestureTakesItsLevel(): void
    {
        $until = new DateTimeImmutable('2026-12-03 UTC');
        $muted = $this->blocks->mute('ada', 'bob', $until);
        $ignored = $this->blocks->ignore('ada', 'cyd');
        $blocked = $this->blocks->block('ada', 'dan');

        self::assertSame(['ada', 'member:bob', RestrictionLevel::Mute], [$muted->owner, $muted->target->key(), $muted->level]);
        self::assertEquals($this->clock->now(), $muted->since);
        self::assertSame($until, $muted->until);
        self::assertSame(RestrictionLevel::Ignore, $ignored->level);
        self::assertNull($ignored->until);
        self::assertSame(RestrictionLevel::Block, $blocked->level);
        self::assertSame([$muted, $ignored, $blocked], $this->store->restrictionsOf('ada'));
        self::assertEquals([
            new RestrictionAdded('ada', TargetKind::Member, 'bob', RestrictionLevel::Mute),
            new RestrictionAdded('ada', TargetKind::Member, 'cyd', RestrictionLevel::Ignore),
            new RestrictionAdded('ada', TargetKind::Member, 'dan', RestrictionLevel::Block),
        ], $this->events->events);
    }

    public function testAMeasureOnTheSameTargetIsReplaced(): void
    {
        $this->blocks->mute('ada', 'bob');
        $this->clock->modify('+1 hour');
        $blocked = $this->blocks->block('ada', 'bob');

        self::assertSame([$blocked], $this->store->restrictionsOf('ada'));
        self::assertEquals($this->clock->now(), $blocked->since);
        self::assertCount(2, $this->events->events);
    }

    public function testAGroupOrADomainIsMutedOrIgnored(): void
    {
        $group = $this->blocks->restrict('ada', Target::group('memes'), RestrictionLevel::Ignore);
        $domain = $this->blocks->restrict('ada', Target::domain('example.com'), RestrictionLevel::Mute);

        self::assertSame([$group], $this->blocks->restrictionsOf('ada', TargetKind::Group));
        self::assertSame([$domain], $this->blocks->restrictionsOf('ada', TargetKind::Domain));
        self::assertSame([], $this->blocks->restrictionsOf('ada', TargetKind::Member));
        self::assertSame([$group, $domain], $this->blocks->restrictionsOf('ada'));
        self::assertEquals(new RestrictionAdded('ada', TargetKind::Domain, 'example.com', RestrictionLevel::Mute), $this->events->events[1]);
    }

    public function testAGroupIsNeverBlocked(): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains('Only a member is blocked: a group or a domain is muted or ignored.');

        $this->blocks->restrict('ada', Target::group('memes'), RestrictionLevel::Block);
    }

    public function testADomainIsNeverBlocked(): void
    {
        $this->expectExceptionMessageIsOrContains('Only a member is blocked');

        $this->blocks->restrict('ada', Target::domain('example.com'), RestrictionLevel::Block);
    }

    public function testNoMemberRestrictsThemselves(): void
    {
        try {
            $this->blocks->block('ada', 'ada');
            self::fail('A member blocked themselves.');
        } catch (SelfRestrictionRefused $selfRestrictionRefused) {
            self::assertSame('The member "ada" cannot block, ignore or mute themselves.', $selfRestrictionRefused->getMessage());
        }

        self::assertSame([], $this->store->restrictionsOf('ada'));
        self::assertSame([], $this->events->events);
    }

    public function testAGroupNamedLikeTheOwnerIsNotTheOwner(): void
    {
        self::assertSame(TargetKind::Group, $this->blocks->restrict('ada', Target::group('ada'), RestrictionLevel::Mute)->target->kind);
    }

    public function testAMeasureEndsAfterNow(): void
    {
        $this->expectExceptionMessageIsOrContains('A measure that ends ends after now.');

        $this->blocks->mute('ada', 'bob', $this->clock->now());
    }

    public function testAMeasureEndingASecondFromNowIsTaken(): void
    {
        $until = $this->clock->now()->modify('+1 second');

        self::assertSame($until, $this->blocks->mute('ada', 'bob', $until)->until);
    }

    public function testTheOwnerIsChecked(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->restrict('ada@example.org', Target::group('g'), RestrictionLevel::Mute);
    }

    public function testAMemberHoldsTenThousandRestrictionsAtMost(): void
    {
        for ($i = 1; $i < UserBlocks::MAX_RESTRICTIONS; ++$i) {
            $this->store->save(new Restriction('ada', Target::member('m'.$i), RestrictionLevel::Mute, $this->clock->now()));
        }

        $this->blocks->mute('ada', 'last');
        $this->blocks->block('ada', 'last');
        self::assertSame(UserBlocks::MAX_RESTRICTIONS, $this->store->countRestrictionsOf('ada'));

        $this->expectException(RestrictionLimitReached::class);
        $this->expectExceptionMessageIsOrContains('The member "ada" holds 10000 restrictions');

        $this->blocks->mute('ada', 'one-more');
    }

    public function testLiftingRemovesTheMeasure(): void
    {
        $this->blocks->ignore('ada', 'bob');

        self::assertTrue($this->blocks->lift('ada', Target::member('bob')));
        self::assertFalse($this->blocks->lift('ada', Target::member('bob')));
        self::assertNull($this->store->find('ada', Target::member('bob')));
        self::assertEquals([
            new RestrictionAdded('ada', TargetKind::Member, 'bob', RestrictionLevel::Ignore),
            new RestrictionLifted('ada', TargetKind::Member, 'bob'),
        ], $this->events->events);
    }

    public function testLiftingChecksTheOwner(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->lift(' ', Target::member('bob'));
    }

    public function testAMeasureThatEndedIsNoLongerReadButStaysUntilPurged(): void
    {
        $this->blocks->mute('ada', 'bob', $this->clock->now()->modify('+1 hour'));
        $this->blocks->ignore('ada', 'cyd');
        $this->blocks->addFilter('ada', new FilterDefinition('T', [new Keyword('x')], [Context::Feed], expiresIn: 3600));

        $kept = $this->blocks->addFilter('ada', new FilterDefinition('U', [new Keyword('y')], [Context::Feed]));

        self::assertInstanceOf(Restriction::class, $this->blocks->restrictionOn('ada', Target::member('bob')));
        $this->clock->modify('+1 hour');

        self::assertNull($this->blocks->restrictionOn('ada', Target::member('bob')));
        self::assertNull($this->blocks->restrictionOn('ada', Target::member('nobody')));
        self::assertSame(['cyd'], array_map(static fn (Restriction $restriction): string => $restriction->target->value, $this->blocks->restrictionsOf('ada')));
        self::assertSame([$kept], $this->blocks->filtersOf('ada'));
        self::assertSame(2, $this->store->countRestrictionsOf('ada'));

        self::assertSame(2, $this->blocks->purgeExpired());
        self::assertSame(1, $this->store->countRestrictionsOf('ada'));
        self::assertSame([$kept], $this->store->filtersOf('ada'));
        self::assertSame(0, $this->blocks->purgeExpired());
    }

    public function testAFilterIsSavedWithAnIdentifierAndItsEnd(): void
    {
        $definition = new FilterDefinition('Spoilers', [new Keyword('spoiler')], [Context::Feed], FilterAction::Hide, 3600);
        $filter = $this->blocks->addFilter('ada', $definition);

        self::assertTrue(Ulid::isValid($filter->id, Ulid::FORMAT_BASE_32));
        self::assertSame('ada', $filter->owner);
        self::assertSame($definition, $filter->definition);
        self::assertEquals($this->clock->now(), $filter->since);
        self::assertEquals(new DateTimeImmutable('2026-12-02 11:00:00 UTC'), $filter->until);
        self::assertSame($filter, $this->store->findFilter('ada', $filter->id));
        self::assertNull($this->blocks->addFilter('ada', new FilterDefinition('T', [new Keyword('x')], [Context::Feed]))->until);
        self::assertSame([], $this->events->events);
    }

    public function testAMemberKeepsFiftyFiltersAtMost(): void
    {
        for ($i = 0; $i < UserBlocks::MAX_FILTERS; ++$i) {
            $this->blocks->addFilter('ada', new FilterDefinition('T'.$i, [new Keyword('x')], [Context::Feed]));
        }

        $this->expectException(RestrictionLimitReached::class);
        $this->expectExceptionMessageIsOrContains('The member "ada" holds 50 keyword filters');

        $this->blocks->addFilter('ada', new FilterDefinition('T', [new Keyword('x')], [Context::Feed]));
    }

    public function testAddingAFilterChecksTheOwner(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->addFilter('', new FilterDefinition('T', [new Keyword('x')], [Context::Feed]));
    }

    public function testUpdatingAFilterKeepsItsIdentifierAndCountsItsLifeFromNow(): void
    {
        $filter = $this->blocks->addFilter('ada', new FilterDefinition('T', [new Keyword('x')], [Context::Feed], expiresIn: 3600));
        $this->clock->modify('+30 minutes');
        $definition = new FilterDefinition('U', [new Keyword('y')], [Context::Messages], FilterAction::Hide, 600);
        $updated = $this->blocks->updateFilter('ada', $filter->id, $definition);

        self::assertSame($filter->id, $updated->id);
        self::assertSame('ada', $updated->owner);
        self::assertSame($definition, $updated->definition);
        self::assertEquals(new DateTimeImmutable('2026-12-02 10:00:00 UTC'), $updated->since);
        self::assertEquals(new DateTimeImmutable('2026-12-02 10:40:00 UTC'), $updated->until);
        self::assertSame([$updated], $this->store->filtersOf('ada'));
        self::assertNull($this->blocks->updateFilter('ada', $filter->id, new FilterDefinition('V', [new Keyword('z')], [Context::Feed]))->until);
    }

    public function testUpdatingAnotherMembersFilterIsRefused(): void
    {
        $filter = $this->blocks->addFilter('ada', new FilterDefinition('T', [new Keyword('x')], [Context::Feed]));

        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The member has no keyword filter "%s".', $filter->id));

        $this->blocks->updateFilter('bob', $filter->id, new FilterDefinition('U', [new Keyword('y')], [Context::Feed]));
    }

    public function testUpdatingChecksTheOwner(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->updateFilter('a@b', 'x', new FilterDefinition('U', [new Keyword('y')], [Context::Feed]));
    }

    public function testRemovingAFilter(): void
    {
        $filter = $this->blocks->addFilter('ada', new FilterDefinition('T', [new Keyword('x')], [Context::Feed]));

        self::assertFalse($this->blocks->removeFilter('bob', $filter->id));
        self::assertTrue($this->blocks->removeFilter('ada', $filter->id));
        self::assertFalse($this->blocks->removeFilter('ada', $filter->id));
        self::assertSame([], $this->store->filtersOf('ada'));
    }

    public function testRemovingChecksTheOwner(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->removeFilter('a@b', 'x');
    }

    /**
     * @return iterable<string, array{string, RestrictionLevel, string, string, Interaction, bool}>
     */
    public static function interactions(): iterable
    {
        yield 'blocked replies' => ['ada', RestrictionLevel::Block, 'bob', 'ada', Interaction::Reply, false];
        yield 'blocker replies' => ['ada', RestrictionLevel::Block, 'ada', 'bob', Interaction::Reply, false];
        yield 'blocked follows' => ['ada', RestrictionLevel::Block, 'bob', 'ada', Interaction::Follow, false];
        yield 'ignored writes' => ['ada', RestrictionLevel::Ignore, 'bob', 'ada', Interaction::Message, false];
        yield 'ignored mentions' => ['ada', RestrictionLevel::Ignore, 'bob', 'ada', Interaction::Mention, true];
        yield 'ignorer writes' => ['ada', RestrictionLevel::Ignore, 'ada', 'bob', Interaction::Message, true];
        yield 'muted writes' => ['ada', RestrictionLevel::Mute, 'bob', 'ada', Interaction::Message, true];
        yield 'a third member writes' => ['ada', RestrictionLevel::Block, 'cyd', 'ada', Interaction::Message, true];
    }

    #[DataProvider('interactions')]
    public function testInteractionsFollowTheMeasures(string $owner, RestrictionLevel $level, string $actor, string $recipient, Interaction $interaction, bool $allowed): void
    {
        $this->blocks->restrict($owner, Target::member('ada' === $owner ? 'bob' : 'ada'), $level);

        self::assertSame($allowed, $this->blocks->canInteract($actor, $recipient, $interaction));
    }

    public function testAMemberInteractsWithThemselves(): void
    {
        self::assertTrue($this->blocks->canInteract('ada', 'ada', Interaction::Reply));
    }

    public function testAnEndedBlockNoLongerRefuses(): void
    {
        $this->blocks->block('ada', 'bob', $this->clock->now()->modify('+1 day'));
        $this->blocks->mute('bob', 'ada');
        self::assertFalse($this->blocks->canInteract('bob', 'ada', Interaction::Reply));

        $this->clock->modify('+1 day');

        self::assertTrue($this->blocks->canInteract('bob', 'ada', Interaction::Reply));
    }

    public function testInteractingChecksBothMembers(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->canInteract('ada', 'bob@example.org', Interaction::Reply);
    }

    public function testInteractingChecksTheActor(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->canInteract('ada@example.org', 'bob', Interaction::Reply);
    }

    public function testTheRecipientsToNotify(): void
    {
        $this->blocks->mute('m-member', 'bob');
        $this->blocks->restrict('m-group', Target::group('memes'), RestrictionLevel::Mute);
        $this->blocks->restrict('m-domain', Target::domain('example.com'), RestrictionLevel::Ignore);
        $this->blocks->restrict('m-other-domain', Target::domain('example.org'), RestrictionLevel::Ignore);
        $this->blocks->block('bob', 'blocked');
        $this->blocks->mute('bob', 'muted-by-author');
        $this->blocks->addFilter('f-hide', new FilterDefinition('S', [new Keyword('spoiler')], [Context::Notifications], FilterAction::Hide));
        $this->blocks->addFilter('f-warn', new FilterDefinition('S', [new Keyword('spoiler')], [Context::Notifications]));
        $this->blocks->addFilter('f-feed', new FilterDefinition('S', [new Keyword('spoiler')], [Context::Feed], FilterAction::Hide));
        $this->blocks->addFilter('f-other', new FilterDefinition('S', [new Keyword('hockey')], [Context::Notifications], FilterAction::Hide));

        $content = new Content('bob', 'a spoiler', ['general', 'memes'], ['news.example.com']);

        self::assertSame(
            ['cyd', 'm-other-domain', 'muted-by-author', 'f-warn', 'f-feed', 'f-other'],
            $this->blocks->recipientsToNotify($content, ['m-member', 'cyd', 'bob', 'm-group', 'm-domain', 'm-other-domain', 'blocked', 'muted-by-author', 'f-hide', 'f-warn', 'cyd', 'f-feed', 'f-other']),
        );
    }

    public function testAnEndedMeasureNoLongerSilences(): void
    {
        $this->blocks->mute('ada', 'bob', $this->clock->now()->modify('+1 hour'));
        $this->blocks->block('bob', 'cyd', $this->clock->now()->modify('+1 hour'));

        $content = new Content('bob', 'hi');

        self::assertSame([], $this->blocks->recipientsToNotify($content, ['ada', 'cyd']));
        $this->clock->modify('+1 hour');
        self::assertSame(['ada', 'cyd'], $this->blocks->recipientsToNotify($content, ['ada', 'cyd']));
    }

    public function testNoRecipientLeftIsNoRecipientAndNoRead(): void
    {
        $store = new CountingStore();
        $blocks = new UserBlocks($store, $this->clock);

        self::assertSame([], $blocks->recipientsToNotify(new Content('bob', 'hi'), []));
        self::assertSame([], $blocks->recipientsToNotify(new Content('bob', 'hi'), ['bob', 'bob']));
        self::assertSame(0, $store->reads);

        $blocks->mute('dan', 'bob');
        self::assertSame(['ada', 'cyd'], $blocks->recipientsToNotify(new Content('bob', 'hi', [], ['news.example.com']), ['bob', 'ada', 'ada', 'dan', 'cyd']));
        self::assertSame(3, $store->reads);
    }

    public function testAThousandRecipientsAreCheckedAtOnce(): void
    {
        $recipients = array_map(static fn (int $i): string => 'm'.$i, range(1, UserBlocks::MAX_RECIPIENTS));

        self::assertSame($recipients, $this->blocks->recipientsToNotify(new Content('bob', 'hi'), $recipients));
    }

    public function testMoreThanAThousandRecipientsAreRefused(): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains('A notification is checked for 1000 recipients at most at once.');

        $this->blocks->recipientsToNotify(new Content('bob', 'hi'), array_map(static fn (int $i): string => 'm'.$i, range(0, UserBlocks::MAX_RECIPIENTS)));
    }

    public function testTheRecipientsAreChecked(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->recipientsToNotify(new Content('bob', 'hi'), ['ada@example.org']);
    }

    public function testTheRecipientsAreCheckedBeforeAnyRead(): void
    {
        $store = new CountingStore();
        $blocks = new UserBlocks($store, $this->clock);

        try {
            $blocks->recipientsToNotify(new Content('bob', 'hi'), ['ada', 'ada@example.org']);
            self::fail('A recipient that is an email address is refused.');
        } catch (InvalidUserBlock) {
            self::assertSame(0, $store->reads);
        }
    }

    public function testEveryRecipientTheAuthorBlocksIsLeftOut(): void
    {
        $this->blocks->block('bob', 'cyd');
        $this->blocks->block('bob', 'dan');

        self::assertSame(['ada'], $this->blocks->recipientsToNotify(new Content('bob', 'hi'), ['cyd', 'ada', 'dan']));
    }

    public function testOneRecipient(): void
    {
        $this->blocks->mute('ada', 'bob');

        self::assertFalse($this->blocks->notifies('ada', new Content('bob', 'hi')));
        self::assertTrue($this->blocks->notifies('cyd', new Content('bob', 'hi')));
        self::assertFalse($this->blocks->notifies('bob', new Content('bob', 'hi')));
    }

    public function testADomainNamedOnlyByDigitsIsATarget(): void
    {
        $this->blocks->restrict('ada', Target::domain('123'), RestrictionLevel::Mute);

        self::assertSame([], $this->blocks->recipientsToNotify(new Content('bob', 'hi', [], ['45.123']), ['ada']));
    }

    public function testTheViewerFilterReadsTheViewersMeasuresAndFilters(): void
    {
        $this->blocks->ignore('ada', 'bob');
        $this->blocks->ignore('cyd', 'dan');
        $this->blocks->addFilter('ada', new FilterDefinition('Spoilers', [new Keyword('spoiler')], [Context::Feed]));

        $filter = $this->blocks->viewerFilter('ada');

        self::assertSame('ada', $filter->viewer);
        self::assertSame(HiddenBecause::Member, $filter->decide(new Content('bob', 'x'), Context::Feed)->because);
        self::assertTrue($filter->decide(new Content('dan', 'x'), Context::Feed)->isShown());
        self::assertSame(['Spoilers'], $filter->decide(new Content('dan', 'spoiler'), Context::Feed)->filters);
    }

    public function testTheViewerFilterReadsTheClock(): void
    {
        $this->blocks->ignore('ada', 'bob', $this->clock->now()->modify('+1 hour'));
        $this->clock->modify('+1 hour');

        self::assertTrue($this->blocks->viewerFilter('ada')->isEmpty());
    }

    public function testTheViewerIsChecked(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->viewerFilter('ada@example.org');
    }

    public function testForgettingAMemberForgetsBothSides(): void
    {
        $this->blocks->block('ada', 'bob');
        $this->blocks->mute('bob', 'ada');
        $this->blocks->ignore('cyd', 'ada');
        $this->blocks->ignore('cyd', 'dan');
        $this->blocks->addFilter('ada', new FilterDefinition('T', [new Keyword('x')], [Context::Feed]));

        $this->blocks->forgetMember('ada');

        self::assertSame([], $this->store->restrictionsOf('ada'));
        self::assertSame([], $this->store->filtersOf('ada'));
        self::assertSame([], $this->store->restrictionsOf('bob'));
        self::assertSame(['dan'], array_map(static fn (Restriction $restriction): string => $restriction->target->value, $this->store->restrictionsOf('cyd')));
    }

    public function testForgettingChecksTheMember(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        $this->blocks->forgetMember('');
    }

    public function testTheServiceWorksWithoutADispatcher(): void
    {
        $blocks = new UserBlocks($this->store, $this->clock);
        $blocks->block('ada', 'bob');

        self::assertTrue($blocks->lift('ada', Target::member('bob')));
        self::assertSame([], $this->events->events);
    }

    public function testAFilterLastsItsLengthWhenTheClocksGoBack(): void
    {
        $clock = new MockClock('2026-11-01 01:45:00', 'America/Toronto');
        $filter = new UserBlocks($this->store, $clock, $this->events)->addFilter('ada', new FilterDefinition('T', [new Keyword('x')], [Context::Feed], expiresIn: 3_600));

        self::assertSame($clock->now()->getTimestamp() + 3_600, $filter->until?->getTimestamp());
    }
}
