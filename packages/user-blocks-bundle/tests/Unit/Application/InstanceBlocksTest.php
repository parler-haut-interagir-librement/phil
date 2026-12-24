<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Application\Exception\InstanceBlockRefused;
use Phil\UserBlocksBundle\Application\InstanceBlock;
use Phil\UserBlocksBundle\Application\InstanceBlocks;
use Phil\UserBlocksBundle\Infrastructure\Memory\InMemoryInstanceBlocksStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(InstanceBlocks::class)]
#[CoversClass(InstanceBlock::class)]
#[CoversClass(InstanceBlockRefused::class)]
final class InstanceBlocksTest extends TestCase
{
    private MockClock $clock;

    private InstanceBlocks $instance;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-21 10:00:00');
        $this->instance = new InstanceBlocks(new InMemoryInstanceBlocksStore(), $this->clock);
    }

    public function testAMeasureChangedKeepsWhenItWasFirstTaken(): void
    {
        $first = $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Mute);
        $this->clock->modify('+1 day');
        $changed = $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Ignore);

        self::assertEquals(new DateTimeImmutable('2026-12-21 10:00:00'), $first->since);
        self::assertEquals($first->since, $changed->since);
        self::assertSame(RestrictionLevel::Ignore, $this->instance->on(Target::domain('spam.example'))?->level);
        self::assertCount(1, $this->instance->all());
        self::assertNull($this->instance->on(Target::group('trolls')));
    }

    public function testTheInstanceMeasuresNeitherAMemberNorBlocks(): void
    {
        try {
            $this->instance->take(Target::member('member-1'), RestrictionLevel::Mute);
            self::fail('A member was measured.');
        } catch (InstanceBlockRefused $instanceBlockRefused) {
            self::assertSame('The instance mutes or ignores a group or a domain; a member is left to moderation.', $instanceBlockRefused->getMessage());
        }

        $this->expectException(InstanceBlockRefused::class);
        $this->expectExceptionMessageIsOrContains('The instance mutes or ignores; only a member blocks another member.');

        $this->instance->take(Target::group('trolls'), RestrictionLevel::Block);
    }

    public function testTheInstanceHoldsALimitedNumberOfMeasures(): void
    {
        for ($i = 0; $i < InstanceBlocks::MAX_BLOCKS; ++$i) {
            $this->instance->take(Target::group('group-'.$i), RestrictionLevel::Mute);
        }

        $this->instance->take(Target::group('group-0'), RestrictionLevel::Ignore);
        self::assertCount(InstanceBlocks::MAX_BLOCKS, $this->instance->all());

        $this->expectException(InstanceBlockRefused::class);
        $this->expectExceptionMessageIsOrContains('The instance holds 1000 measures at most.');

        $this->instance->take(Target::group('one-more'), RestrictionLevel::Mute);
    }

    public function testAMemberLiftsAMeasureForThemselvesThenTakesItBack(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Mute);

        self::assertFalse($this->instance->liftFor('member-1', Target::domain('other.example')));
        self::assertFalse($this->instance->isLiftedBy('member-1', Target::domain('other.example')));
        self::assertTrue($this->instance->liftFor('member-1', Target::domain('spam.example')));
        self::assertTrue($this->instance->isLiftedBy('member-1', Target::domain('spam.example')));
        self::assertFalse($this->instance->isLiftedBy('member-2', Target::domain('spam.example')));

        $this->instance->restoreFor('member-1', Target::domain('spam.example'));

        self::assertFalse($this->instance->isLiftedBy('member-1', Target::domain('spam.example')));
    }

    public function testAMemberIsNamedAsTheLibraryNamesThem(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Mute);

        $refused = 0;

        foreach ([
            fn (): bool => $this->instance->liftFor('a@b.example', Target::domain('spam.example')),
            fn (): bool => $this->instance->isLiftedBy('a@b.example', Target::domain('spam.example')),
            fn (): null => $this->instance->restoreFor('a@b.example', Target::domain('spam.example')),
        ] as $call) {
            try {
                $call();
            } catch (InvalidUserBlock) {
                ++$refused;
            }
        }

        self::assertSame(3, $refused);
    }

    public function testRemovingAMeasureSaysWhetherThereWasOne(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Mute);
        $this->instance->liftFor('member-1', Target::domain('spam.example'));

        self::assertFalse($this->instance->remove(Target::group('trolls')));
        self::assertTrue($this->instance->remove(Target::domain('spam.example')));
        self::assertSame([], $this->instance->all());
        self::assertFalse($this->instance->isLiftedBy('member-1', Target::domain('spam.example')));
    }
}
