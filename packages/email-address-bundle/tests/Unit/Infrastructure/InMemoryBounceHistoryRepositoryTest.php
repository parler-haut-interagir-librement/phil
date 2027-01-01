<?php

declare(strict_types=1);

namespace Phil\EmailAddressBundle\Tests\Unit\Infrastructure;

use DateInterval;
use DateTimeImmutable;
use Phil\EmailAddressBundle\Infrastructure\InMemory\InMemoryBounceHistoryRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(InMemoryBounceHistoryRepository::class)]
final class InMemoryBounceHistoryRepositoryTest extends TestCase
{
    public function testAClaimLastsUntilItsEnd(): void
    {
        $clock = new MockClock('2026-11-20 10:00:00');
        $history = new InMemoryBounceHistoryRepository($clock);
        $until = $clock->now()->modify('+1 hour');

        self::assertTrue($history->claim('notice', $until));
        self::assertFalse($history->claim('notice', $until));
        $clock->modify('+59 minutes 59 seconds');
        self::assertFalse($history->claim('notice', $until));
        $clock->modify('+1 second');
        self::assertTrue($history->claim('notice', $until));
    }

    public function testAReleasedKeyIsClaimedAgain(): void
    {
        $history = new InMemoryBounceHistoryRepository();
        $until = new DateTimeImmutable('+1 hour');
        $history->claim('notice', $until);
        $history->claim('other', $until);

        $history->release('notice');

        self::assertTrue($history->claim('notice', $until));
        self::assertFalse($history->claim('other', $until));
    }

    public function testTheSameNoticeCountsOnce(): void
    {
        $history = new InMemoryBounceHistoryRepository();
        $now = new DateTimeImmutable();

        self::assertSame(1, $history->recordSoftBounce('ada', 'notice', $now, $now->modify('-30 days')));
        self::assertSame(1, $history->recordSoftBounce('ada', 'notice', $now, $now->modify('-30 days')));
        self::assertSame(2, $history->recordSoftBounce('ada', 'other', $now, $now->modify('-30 days')));
    }

    public function testTheSoftBouncesWithinTheWindowAreCountedAndForgotten(): void
    {
        $clock = new MockClock('2026-11-20 10:00:00');
        $history = new InMemoryBounceHistoryRepository($clock);
        $now = $clock->now();

        self::assertSame(1, $history->recordSoftBounce('ada', 'n1', $now->modify('-3 days'), $now->modify('-30 days')));
        self::assertSame(2, $history->recordSoftBounce('ada', 'n2', $now, $now->modify('-3 days')));
        self::assertSame(2, $history->recordSoftBounce('ada', 'n3', $now, $now->modify('-2 days')));
        self::assertSame(1, $history->recordSoftBounce('grace', 'n4', $now, $now->modify('-2 days')));

        $history->forgetSoftBounces('ada');
        self::assertSame(1, $history->recordSoftBounce('ada', 'n5', $now, $now->modify('-2 days')));
        self::assertSame(2, $history->recordSoftBounce('grace', 'n6', $now, $now->modify('-2 days')));
    }

    public function testASoftBounceCountsToTheLastSecondOfTheWindow(): void
    {
        $clock = new MockClock('2026-11-20 10:00:00');
        $history = new InMemoryBounceHistoryRepository($clock);

        $history->recordSoftBounce('ada', 'n1', $clock->now(), $clock->now()->sub(new DateInterval('P1D')));

        $clock->modify('+1 day');
        self::assertSame(2, $history->recordSoftBounce('ada', 'n2', $clock->now(), $clock->now()->sub(new DateInterval('P1D'))));
        $clock->modify('+1 day +1 second');
        self::assertSame(1, $history->recordSoftBounce('ada', 'n3', $clock->now(), $clock->now()->sub(new DateInterval('P1D'))));
    }

    public function testAWindowOfThirtyOneDaysLastsThroughFebruary(): void
    {
        $clock = new MockClock('2027-02-10 10:00:00');
        $history = new InMemoryBounceHistoryRepository($clock);
        $window = new DateInterval('P31D');

        $history->recordSoftBounce('ada', 'n1', $clock->now(), $clock->now()->sub($window));
        $clock->modify('2027-03-12 10:00:00');
        self::assertSame(2, $history->recordSoftBounce('ada', 'n2', $clock->now(), $clock->now()->sub($window)));
    }

    public function testAResetForgetsEverything(): void
    {
        $history = new InMemoryBounceHistoryRepository();
        $until = new DateTimeImmutable('+1 hour');
        $history->claim('notice', $until);
        $history->recordSoftBounce('ada', 'n7', new DateTimeImmutable(), new DateTimeImmutable('-1 day'));

        $history->reset();

        self::assertTrue($history->claim('notice', $until));
        self::assertSame(1, $history->recordSoftBounce('ada', 'n8', new DateTimeImmutable(), new DateTimeImmutable('-1 day')));
    }
}
