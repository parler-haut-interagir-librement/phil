<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Application\InstanceBlock;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the measures of the instance does the same way.
 */
abstract class InstanceBlocksStoreTestCase extends TestCase
{
    abstract protected function store(): InstanceBlocksStoreInterface;

    public function testAMeasureIsKeptThenReplacedInItsPlace(): void
    {
        $store = $this->store();
        $since = new DateTimeImmutable('2026-12-01 10:00:00');
        $store->save(new InstanceBlock(Target::domain('spam.example'), RestrictionLevel::Mute, $since));
        $store->save(new InstanceBlock(Target::group('trolls'), RestrictionLevel::Ignore, $since));
        $store->save(new InstanceBlock(Target::domain('spam.example'), RestrictionLevel::Ignore, $since));

        $all = $store->all();

        self::assertCount(2, $all);
        self::assertTrue($all[0]->target->equals(Target::domain('spam.example')));
        self::assertSame(RestrictionLevel::Ignore, $all[0]->level);
        self::assertEquals($since, $all[0]->since);
        self::assertTrue($all[1]->target->equals(Target::group('trolls')));
    }

    public function testALiftIsKeptOnceAndRestored(): void
    {
        $store = $this->store();
        $store->lift('member-1', Target::domain('spam.example'));
        $store->lift('member-1', Target::domain('spam.example'));
        $store->lift('member-1', Target::group('trolls'));
        $store->lift('member-2', Target::group('trolls'));

        self::assertSame([
            'member-1' => ['domain:spam.example', 'group:trolls'],
            'member-2' => ['group:trolls'],
        ], $store->liftedBy(['member-1', 'member-2', 'member-3']));
        self::assertSame([], $store->liftedBy([]));

        $store->restore('member-1', Target::domain('spam.example'));
        $store->restore('member-3', Target::domain('spam.example'));

        self::assertSame(['member-1' => ['group:trolls']], $store->liftedBy(['member-1']));

        $store->restore('member-1', Target::group('trolls'));

        self::assertSame([], $store->liftedBy(['member-1']));
    }

    public function testAGroupWithAColonComesBackWhole(): void
    {
        $store = $this->store();
        $store->save(new InstanceBlock(Target::group('guild:north'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01 10:00:00')));

        self::assertTrue($store->all()[0]->target->equals(Target::group('guild:north')));
    }

    public function testRemovingAMeasureDropsItsLiftsOnly(): void
    {
        $store = $this->store();
        $since = new DateTimeImmutable('2026-12-01 10:00:00');
        $store->save(new InstanceBlock(Target::domain('spam.example'), RestrictionLevel::Mute, $since));
        $store->save(new InstanceBlock(Target::group('trolls'), RestrictionLevel::Mute, $since));
        $store->lift('member-1', Target::domain('spam.example'));
        $store->lift('member-1', Target::group('trolls'));
        $store->lift('member-2', Target::domain('spam.example'));

        $store->remove(Target::domain('spam.example'));

        self::assertCount(1, $store->all());
        self::assertTrue($store->all()[0]->target->equals(Target::group('trolls')));
        self::assertSame(['member-1' => ['group:trolls']], $store->liftedBy(['member-1', 'member-2']));
    }

    public function testForgettingAMemberDropsTheirLiftsOnly(): void
    {
        $store = $this->store();
        $store->lift('member-1', Target::domain('spam.example'));
        $store->lift('member-2', Target::domain('spam.example'));

        $store->forget('member-1');

        self::assertSame(['member-2' => ['domain:spam.example']], $store->liftedBy(['member-1', 'member-2']));
    }
}
