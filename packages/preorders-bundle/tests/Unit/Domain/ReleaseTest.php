<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Domain;

use Closure;
use DateTimeImmutable;
use Phil\PreordersBundle\Domain\Exception\InvalidPreorder;
use Phil\PreordersBundle\Domain\Exception\PreorderRefused;
use Phil\PreordersBundle\Domain\Release;
use Phil\PreordersBundle\Domain\ReleaseState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Release::class)]
#[CoversClass(ReleaseState::class)]
#[CoversClass(PreorderRefused::class)]
#[CoversClass(InvalidPreorder::class)]
final class ReleaseTest extends TestCase
{
    public function testAnAnnouncedReleaseTakesPreordersUntilItsLock(): void
    {
        $release = Release::announce('deck-2', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-01'));

        self::assertSame('deck-2', $release->key);
        self::assertSame(ReleaseState::Announced, $release->state());
        self::assertEquals(new DateTimeImmutable('2027-03-01'), $release->expectedOn());
        self::assertEquals(new DateTimeImmutable('2027-02-01'), $release->locksAt());
        self::assertNull($release->releasedAt());
        self::assertFalse($release->isLockedAt(new DateTimeImmutable('2027-01-31 23:59:59')));
        self::assertTrue($release->isLockedAt(new DateTimeImmutable('2027-02-01')));
    }

    public function testWithoutALockTimeItStaysOpenUntilLockedByHand(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'));

        self::assertNull($release->locksAt());
        self::assertFalse($release->isLockedAt(new DateTimeImmutable('2030-01-01')));

        $release->lock(new DateTimeImmutable('2027-01-10'));

        self::assertSame(ReleaseState::Locked, $release->state());
        self::assertEquals(new DateTimeImmutable('2027-01-10'), $release->locksAt());
        self::assertTrue($release->isLockedAt(new DateTimeImmutable('2027-01-01')));
    }

    public function testLockingKeepsAnEarlierLockTimeAndLockingTwiceChangesNothing(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-01'));

        $release->lock(new DateTimeImmutable('2027-02-15'));
        self::assertEquals(new DateTimeImmutable('2027-02-01'), $release->locksAt());

        $release->lock(new DateTimeImmutable('2027-01-01'));
        self::assertEquals(new DateTimeImmutable('2027-02-01'), $release->locksAt());
        self::assertSame(ReleaseState::Locked, $release->state());
    }

    public function testLockingBeforeTheLockTimeBringsItForward(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-01'));

        $release->lock(new DateTimeImmutable('2027-01-15'));

        self::assertEquals(new DateTimeImmutable('2027-01-15'), $release->locksAt());
    }

    public function testPostponingMovesTheDateAndALockThatWouldFallAfterIt(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-20'));

        $release->postpone(new DateTimeImmutable('2027-05-01'));
        self::assertEquals(new DateTimeImmutable('2027-05-01'), $release->expectedOn());
        self::assertEquals(new DateTimeImmutable('2027-02-20'), $release->locksAt());

        $release->postpone(new DateTimeImmutable('2027-02-10'));
        self::assertEquals(new DateTimeImmutable('2027-02-10'), $release->locksAt());

        $release->postpone(new DateTimeImmutable('2027-02-10'));
        self::assertEquals(new DateTimeImmutable('2027-02-10'), $release->locksAt());
    }

    public function testPostponingWithoutALockTimeKeepsNone(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'));

        $release->postpone(new DateTimeImmutable('2027-01-01'));

        self::assertNull($release->locksAt());
    }

    public function testAReleaseComesOutOnceAndIsLockedThen(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'));
        $release->release(new DateTimeImmutable('2027-03-02 09:00'));

        self::assertSame(ReleaseState::Released, $release->state());
        self::assertEquals(new DateTimeImmutable('2027-03-02 09:00'), $release->releasedAt());
        self::assertTrue($release->isLockedAt(new DateTimeImmutable('2020-01-01')));

        $this->expectExceptionObject(PreorderRefused::release('a', ReleaseState::Released, 'come out'));
        $release->release(new DateTimeImmutable('2027-03-03'));
    }

    /**
     * @return iterable<string, array{Closure(Release): void, string}>
     */
    public static function stepsOnAGivenUpRelease(): iterable
    {
        yield 'postpone' => [static fn (Release $release) => $release->postpone(new DateTimeImmutable('2028-01-01')), 'be postponed'];
        yield 'lock' => [static fn (Release $release) => $release->lock(new DateTimeImmutable('2027-01-01')), 'be locked'];
        yield 'release' => [static fn (Release $release) => $release->release(new DateTimeImmutable('2027-01-01')), 'come out'];
        yield 'cancel' => [static fn (Release $release) => $release->cancel(), 'be given up'];
        yield 'schedule the lock' => [static fn (Release $release) => $release->scheduleLock(null, new DateTimeImmutable('2027-01-01')), 'have its lock moved'];
        yield 'reopen' => [static fn (Release $release) => $release->reopen(null, new DateTimeImmutable('2027-01-01')), 'be reopened'];
    }

    /**
     * @param Closure(Release): void $step
     */
    #[DataProvider('stepsOnAGivenUpRelease')]
    public function testAGivenUpReleaseRefusesEveryStep(Closure $step, string $name): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'));
        $release->cancel();

        self::assertSame(ReleaseState::Cancelled, $release->state());
        self::assertTrue($release->isLockedAt(new DateTimeImmutable('2020-01-01')));
        $this->expectExceptionObject(PreorderRefused::release('a', ReleaseState::Cancelled, $name));
        $step($release);
    }

    public function testALockedReleaseMayStillComeOutOrBeGivenUp(): void
    {
        $out = Release::announce('a', new DateTimeImmutable('2027-03-01'));
        $out->lock(new DateTimeImmutable('2027-02-01'));
        $out->postpone(new DateTimeImmutable('2027-04-01'));
        $out->release(new DateTimeImmutable('2027-04-01'));
        self::assertSame(ReleaseState::Released, $out->state());

        $given = Release::announce('b', new DateTimeImmutable('2027-03-01'));
        $given->lock(new DateTimeImmutable('2027-02-01'));
        $given->cancel();
        self::assertSame(ReleaseState::Cancelled, $given->state());
    }

    public function testALockOnTheNewDateOrAtTheLockTimeIsKeptAsItWas(): void
    {
        $lock = new DateTimeImmutable('2027-02-01');
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'), $lock);

        $release->postpone(new DateTimeImmutable('2027-02-01'));
        self::assertSame($lock, $release->locksAt());

        $release->lock(new DateTimeImmutable('2027-02-01'));
        self::assertSame($lock, $release->locksAt());
    }

    public function testTheLockTimeOfAnOpenReleaseIsSetMovedAndCleared(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'));
        $now = new DateTimeImmutable('2027-01-01');

        $release->scheduleLock(new DateTimeImmutable('2027-02-01'), $now);
        self::assertEquals(new DateTimeImmutable('2027-02-01'), $release->locksAt());

        $release->scheduleLock(new DateTimeImmutable('2027-03-01'), $now);
        self::assertEquals(new DateTimeImmutable('2027-03-01'), $release->locksAt());

        $release->scheduleLock(null, $now);
        self::assertNull($release->locksAt());
        self::assertSame(ReleaseState::Announced, $release->state());
    }

    public function testALockedReleaseHasItsLockMovedByReopeningIt(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-01'));

        $this->expectExceptionObject(PreorderRefused::locked('a'));
        $release->scheduleLock(new DateTimeImmutable('2027-02-15'), new DateTimeImmutable('2027-02-01'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badLockTimes(): iterable
    {
        yield 'now' => ['2027-01-01', 'The release "a" cannot lock at a time already past.'];
        yield 'past' => ['2026-12-31', 'The release "a" cannot lock at a time already past.'];
        yield 'after the expected date' => ['2027-03-01 00:00:01', 'The release "a" cannot lock after its expected date.'];
    }

    #[DataProvider('badLockTimes')]
    public function testALockTimeFallsBetweenNowAndTheExpectedDate(string $locksAt, string $message): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-01'));

        try {
            $release->scheduleLock(new DateTimeImmutable($locksAt), new DateTimeImmutable('2027-01-01'));
            self::fail('A lock time out of bounds was taken.');
        } catch (InvalidPreorder $invalidPreorder) {
            self::assertSame($message, $invalidPreorder->getMessage());
        }

        $release->lock(new DateTimeImmutable('2027-01-01'));
        $this->expectExceptionObject(InvalidPreorder::because($message));
        $release->reopen(new DateTimeImmutable($locksAt), new DateTimeImmutable('2027-01-01'));
    }

    public function testALockByHandIsUndone(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'));
        $release->lock(new DateTimeImmutable('2027-01-10'));

        $release->reopen(new DateTimeImmutable('2027-02-01'), new DateTimeImmutable('2027-01-12'));

        self::assertSame(ReleaseState::Announced, $release->state());
        self::assertEquals(new DateTimeImmutable('2027-02-01'), $release->locksAt());
        self::assertFalse($release->isLockedAt(new DateTimeImmutable('2027-01-31 23:59:59')));
        self::assertTrue($release->isLockedAt(new DateTimeImmutable('2027-02-01')));
    }

    public function testALockByTimeIsUndoneAndTheReleaseStaysOpen(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-01'));

        $release->reopen(null, new DateTimeImmutable('2027-02-01'));

        self::assertSame(ReleaseState::Announced, $release->state());
        self::assertNull($release->locksAt());
        self::assertFalse($release->isLockedAt(new DateTimeImmutable('2027-02-28')));
    }

    public function testAnOpenReleaseIsNotReopened(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-01'));

        try {
            $release->reopen(null, new DateTimeImmutable('2027-01-31 23:59:59'));
            self::fail('An open release was reopened.');
        } catch (PreorderRefused $preorderRefused) {
            self::assertSame('The release "a" is not locked: there is nothing to reopen.', $preorderRefused->getMessage());
        }

        self::assertEquals(new DateTimeImmutable('2027-02-01'), $release->locksAt());
    }

    public function testAReleaseOutIsNotReopened(): void
    {
        $release = Release::announce('a', new DateTimeImmutable('2027-03-01'));
        $release->release(new DateTimeImmutable('2027-03-01'));

        $this->expectExceptionObject(PreorderRefused::release('a', ReleaseState::Released, 'be reopened'));
        $release->reopen(null, new DateTimeImmutable('2027-03-02'));
    }

    public function testTheMessageOfARefusal(): void
    {
        self::assertSame('The release "a" is released: it cannot come out.', PreorderRefused::release('a', ReleaseState::Released, 'come out')->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'upper case' => ['Deck'];
        yield 'leading hyphen' => ['-deck'];
        yield 'space' => ['deck 2'];
        yield 'trailing newline' => ["deck\n"];
        yield '65 characters' => [str_repeat('a', 65)];
    }

    #[DataProvider('badKeys')]
    public function testAMalformedKeyIsRefused(string $key): void
    {
        $this->expectException(InvalidPreorder::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not a release key', $key));
        Release::announce($key, new DateTimeImmutable('2027-03-01'));
    }

    public function testTheLongestAndOddestKeys(): void
    {
        self::assertSame(str_repeat('a', 64), Release::announce(str_repeat('a', 64), new DateTimeImmutable())->key);
        self::assertSame('0a._-z', Release::announce('0a._-z', new DateTimeImmutable())->key);
    }

    public function testALockAfterTheExpectedDateIsRefusedButOneOnItIsTaken(): void
    {
        $expected = new DateTimeImmutable('2027-03-01');
        self::assertSame($expected, Release::announce('a', $expected, $expected)->locksAt());

        $this->expectExceptionObject(InvalidPreorder::because('The release "a" cannot lock after its expected date.'));
        Release::announce('a', $expected, $expected->modify('+1 second'));
    }

    public function testARestoredReleaseIsTakenAsKept(): void
    {
        $release = Release::restore('a', new DateTimeImmutable('2027-03-01'), null, ReleaseState::Released, new DateTimeImmutable('2027-03-02'));

        self::assertSame(ReleaseState::Released, $release->state());
        self::assertEquals(new DateTimeImmutable('2027-03-02'), $release->releasedAt());
    }

    public function testOnlyAnnouncedAndLockedArePending(): void
    {
        self::assertSame([true, true, false, false], array_map(static fn (ReleaseState $state): bool => $state->isPending(), ReleaseState::cases()));
    }
}
