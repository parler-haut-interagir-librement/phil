<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Application\InstanceAwareUserBlocksStore;
use Phil\UserBlocksBundle\Application\InstanceBlock;
use Phil\UserBlocksBundle\Application\InstanceBlocks;
use Phil\UserBlocksBundle\Infrastructure\Memory\InMemoryInstanceBlocksStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(InstanceAwareUserBlocksStore::class)]
final class InstanceAwareUserBlocksStoreTest extends TestCase
{
    private InMemoryUserBlocksStore $members;

    private InMemoryInstanceBlocksStore $lifts;

    private InstanceAwareUserBlocksStore $store;

    private InstanceBlocks $instance;

    private UserBlocks $blocks;

    protected function setUp(): void
    {
        $clock = new MockClock('2026-12-21 10:00:00');
        $this->members = new InMemoryUserBlocksStore();
        $this->lifts = new InMemoryInstanceBlocksStore();
        $this->store = new InstanceAwareUserBlocksStore($this->members, $this->lifts);
        $this->instance = new InstanceBlocks($this->lifts, $clock);
        $this->blocks = new UserBlocks($this->store, $clock);
    }

    public function testWithoutMeasuresOfTheInstanceTheMembersOwnAreReadWithoutAskingForLifts(): void
    {
        $counting = new class($this->lifts) implements InstanceBlocksStoreInterface {
            public int $reads = 0;

            public function __construct(private readonly InstanceBlocksStoreInterface $inner)
            {
            }

            public function save(InstanceBlock $block): void
            {
                $this->inner->save($block);
            }

            public function remove(Target $target): void
            {
                $this->inner->remove($target);
            }

            public function all(): array
            {
                return $this->inner->all();
            }

            public function lift(string $member, Target $target): void
            {
                $this->inner->lift($member, $target);
            }

            public function restore(string $member, Target $target): void
            {
                $this->inner->restore($member, $target);
            }

            public function liftedBy(array $members): array
            {
                ++$this->reads;

                return $this->inner->liftedBy($members);
            }

            public function forget(string $member): void
            {
                $this->inner->forget($member);
            }
        };
        $this->store = new InstanceAwareUserBlocksStore($this->members, $counting);
        $this->blocks->mute('member-1', 'member-2');
        $this->blocks->mute('member-1', 'member-3');
        $this->blocks->mute('member-4', 'member-2');

        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Mute);
        $this->instance->remove(Target::domain('spam.example'));

        self::assertEquals($this->members->restrictionsOf('member-1'), $this->store->restrictionsOf('member-1'));
        self::assertCount(2, $this->store->restrictionsOf('member-1'));
        self::assertCount(2, $this->store->restrictionsOn([Target::member('member-2')], ['member-1', 'member-4']));
        $this->instance->take(Target::group('trolls'), RestrictionLevel::Mute);
        self::assertCount(2, $this->store->restrictionsOn([Target::member('member-2')], ['member-1', 'member-4']));
        self::assertSame(0, $counting->reads);
    }

    public function testAMeasureOfTheInstanceReadsAsEachMembersOwnUntilTheyLiftIt(): void
    {
        $this->blocks->mute('member-1', 'member-2');
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Ignore);
        $this->instance->take(Target::group('trolls'), RestrictionLevel::Mute);
        $this->instance->liftFor('member-1', Target::group('trolls'));

        $restrictions = $this->store->restrictionsOf('member-1');

        self::assertCount(2, $restrictions);
        self::assertTrue($restrictions[0]->target->equals(Target::member('member-2')));
        self::assertEquals(new Restriction('member-1', Target::domain('spam.example'), RestrictionLevel::Ignore, new DateTimeImmutable('2026-12-21 10:00:00')), $restrictions[1]);
        self::assertCount(2, $this->store->restrictionsOf('member-3'));
        self::assertSame(1, $this->store->countRestrictionsOf('member-1'));
        self::assertNull($this->store->find('member-3', Target::domain('spam.example')));
    }

    public function testTheMembersOwnMeasureOnTheSameTargetWins(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Ignore);
        $this->blocks->restrict('member-1', Target::domain('spam.example'), RestrictionLevel::Mute);
        $content = new Content('member-9', 'hello', domains: ['spam.example']);

        self::assertCount(1, $this->store->restrictionsOf('member-1'));
        self::assertTrue($this->blocks->viewerFilter('member-1')->decide($content, Context::Feed)->isShown());
        self::assertTrue($this->blocks->viewerFilter('member-2')->decide($content, Context::Feed)->isHidden());
        self::assertSame([], $this->blocks->recipientsToNotify($content, ['member-1', 'member-2']));
    }

    public function testOnlyTheMeasuresOnTheContentsTargetsReachItsNotifications(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Mute);
        $this->instance->take(Target::group('trolls'), RestrictionLevel::Mute);
        $this->instance->liftFor('member-2', Target::group('trolls'));

        $inTrolls = new Content('member-9', 'hello', groups: ['trolls']);

        self::assertSame(['member-2'], $this->blocks->recipientsToNotify($inTrolls, ['member-1', 'member-2', 'member-3']));
        self::assertSame(['member-1', 'member-2'], $this->blocks->recipientsToNotify(new Content('member-9', 'hello'), ['member-1', 'member-2']));
        self::assertSame([], $this->store->restrictionsOn([Target::group('trolls')], []));

        $on = $this->store->restrictionsOn([Target::group('trolls'), Target::domain('other.example')], ['member-1', 'member-2', 'member-3']);

        self::assertSame(['member-1', 'member-3'], array_map(static fn (Restriction $restriction): string => $restriction->owner, $on));
        self::assertTrue($on[0]->target->equals(Target::group('trolls')));
    }

    public function testTheMembersOwnMeasuresComeFirstInTheNotifications(): void
    {
        $this->instance->take(Target::group('trolls'), RestrictionLevel::Mute);
        $this->blocks->restrict('member-1', Target::group('trolls'), RestrictionLevel::Ignore);

        $on = $this->store->restrictionsOn([Target::group('trolls')], ['member-1', 'member-2']);

        self::assertCount(2, $on);
        self::assertSame(['member-1', RestrictionLevel::Ignore], [$on[0]->owner, $on[0]->level]);
        self::assertSame(['member-2', RestrictionLevel::Mute], [$on[1]->owner, $on[1]->level]);
    }

    public function testTheWritesAndTheFiltersAreTheMembersOwn(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Mute);
        $this->instance->liftFor('member-1', Target::domain('spam.example'));

        $this->blocks->block('member-1', 'member-2');
        $filter = $this->blocks->addFilter('member-1', new FilterDefinition('Spoilers', [new Keyword('ending')], [Context::Feed]));

        self::assertCount(1, $this->store->between('member-2', 'member-1'));
        self::assertEquals($filter, $this->store->findFilter('member-1', $filter->id));
        self::assertEquals([$filter], $this->store->filtersOf('member-1'));
        self::assertEquals([$filter], $this->store->filtersFor(['member-1']));

        $this->store->saveFilter(new KeywordFilter($filter->id, 'member-1', $filter->definition, $filter->since, new DateTimeImmutable('2026-12-20')));
        $this->store->save(new Restriction('member-1', Target::member('member-3'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-20')));
        self::assertSame(2, $this->store->purgeExpired(new DateTimeImmutable('2026-12-21')));

        $this->store->remove('member-1', Target::member('member-2'));
        self::assertSame([], $this->members->restrictionsOf('member-1'));
        $this->blocks->addFilter('member-1', new FilterDefinition('Spoilers', [new Keyword('ending')], [Context::Feed]));
        $this->store->removeFilter('member-1', $this->members->filtersOf('member-1')[0]->id);
        self::assertSame([], $this->members->filtersOf('member-1'));
    }

    public function testForgettingAMemberForgetsTheirLifts(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Mute);
        $this->instance->liftFor('member-1', Target::domain('spam.example'));

        $this->blocks->mute('member-1', 'member-2');

        $this->blocks->forgetMember('member-1');

        self::assertSame([], $this->members->restrictionsOf('member-1'));
        self::assertFalse($this->instance->isLiftedBy('member-1', Target::domain('spam.example')));
    }
}
