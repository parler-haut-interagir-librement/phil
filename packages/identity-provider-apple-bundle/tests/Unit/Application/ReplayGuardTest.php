<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Phil\IdentityProviderAppleBundle\Application\Exception\StateNotKept;
use Phil\IdentityProviderAppleBundle\Application\ReplayGuard;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\KeptLocks;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\RefusingPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(ReplayGuard::class)]
#[CoversClass(StateNotKept::class)]
final class ReplayGuardTest extends TestCase
{
    private InMemoryStore $locks;

    protected function setUp(): void
    {
        $this->locks = new InMemoryStore();
    }

    public function testANotificationIsReservedOnceAndKnownOnceCompleted(): void
    {
        $guard = $this->guard(new ArrayAdapter());

        self::assertFalse($guard->isKnown('id'));
        self::assertTrue($guard->reserve('id'));
        self::assertTrue($guard->isKnown('id'), 'A reserved notification is known.');
        self::assertFalse($guard->reserve('id'), 'A notification being acted on is not reserved again.');
        $guard->complete('id');
        self::assertFalse($guard->reserve('id'), 'Nor once acted on.');
        self::assertTrue($guard->reserve('other'));
    }

    public function testANotificationAnotherDeliveryIsReservingIsNotReserved(): void
    {
        $cache = new ArrayAdapter();
        $other = new LockFactory($this->locks)->createLock('phil_idp_apple.notification.'.hash('xxh128', 'id'));
        self::assertTrue($other->acquire());

        self::assertFalse($this->guard($cache)->reserve('id'), 'The same notification, at the same time, on another server.');
        self::assertSame([], $cache->getValues(), 'Nothing is written.');
        self::assertTrue($other->isAcquired());

        $other->release();
        self::assertTrue($this->guard($cache)->reserve('id'));
    }

    public function testTheLockIsReleasedWhateverTheOutcome(): void
    {
        $key = 'phil_idp_apple.notification.'.hash('xxh128', 'id');
        $probe = new LockFactory($this->locks);
        $guard = $this->guard(new ArrayAdapter());

        $guard->reserve('id');
        self::assertTrue($probe->createLock($key)->acquire(), 'Released once reserved.');
        $probe->createLock($key)->release();

        $guard->reserve('id');
        $lock = $probe->createLock($key);
        self::assertTrue($lock->acquire(), 'Released once refused.');
        $lock->release();

        try {
            $this->guard(new RefusingPool())->reserve('id');
            self::fail('A reservation not written fails.');
        } catch (StateNotKept) {
            self::assertTrue($probe->createLock($key)->acquire(), 'Released once failed.');
        }
    }

    public function testAReservationThePoolDoesNotSaveThrows(): void
    {
        $this->expectExceptionObject(StateNotKept::notification());
        $this->guard(new RefusingPool())->reserve('id');
    }

    public function testAMarkThePoolDoesNotSaveThrows(): void
    {
        $guard = $this->guard(new RefusingPool(saves: 1));
        self::assertTrue($guard->reserve('id'));

        $this->expectExceptionObject(StateNotKept::notification());
        $guard->complete('id');
    }

    public function testAReleasedNotificationIsReservedAgain(): void
    {
        $guard = $this->guard(new ArrayAdapter());
        $guard->reserve('id');
        $guard->release('id');

        self::assertFalse($guard->isKnown('id'));
        self::assertTrue($guard->reserve('id'));
    }

    public function testAReservationEndsAfterItsMinutes(): void
    {
        $clock = new MockClock();
        $guard = $this->guard(new ArrayAdapter(clock: $clock), reservation: 30);
        $guard->reserve('id');

        $clock->sleep(29);
        self::assertFalse($guard->reserve('id'));
        $clock->sleep(2);
        self::assertTrue($guard->reserve('id'), 'A delivery that died halfway is retried.');
    }

    public function testTheDefaultReservationIsFiveMinutes(): void
    {
        $clock = new MockClock();
        $guard = new ReplayGuard(new ArrayAdapter(clock: $clock), new LockFactory($this->locks));
        $guard->reserve('id');

        $clock->sleep(299);
        self::assertTrue($guard->isKnown('id'));
        $clock->sleep(1);
        self::assertFalse($guard->isKnown('id'));
    }

    public function testANotificationIsForgottenAfterTheLifetime(): void
    {
        $clock = new MockClock();
        $guard = $this->guard(new ArrayAdapter(clock: $clock), 60);
        $guard->reserve('id');
        $guard->complete('id');

        $clock->sleep(59);
        self::assertTrue($guard->isKnown('id'));
        $clock->sleep(2);
        self::assertFalse($guard->isKnown('id'));
    }

    public function testTheDefaultLifetimeIsADay(): void
    {
        $clock = new MockClock();
        $guard = new ReplayGuard(new ArrayAdapter(clock: $clock), new LockFactory($this->locks));
        $guard->reserve('id');
        $guard->complete('id');

        $clock->sleep(86_399);
        self::assertTrue($guard->isKnown('id'));
        $clock->sleep(1);
        self::assertFalse($guard->isKnown('id'));
    }

    public function testTheKeyOfANotificationStartsWithThePrefix(): void
    {
        $cache = new ArrayAdapter();
        $this->guard($cache)->reserve('a');

        self::assertSame(['phil_idp_apple.notification.'.hash('xxh128', 'a')], array_keys($cache->getValues()));
    }

    public function testTheStableIdentifierOfANotification(): void
    {
        self::assertSame(hash('sha256', "https://appleid.apple.com\0a"), ReplayGuard::notificationId('a'));
    }

    public function testTheMessagesOfAStateNotKept(): void
    {
        self::assertSame('The notification could not be marked as received.', StateNotKept::notification()->getMessage());
    }

    private function guard(ArrayAdapter $cache, int $lifetime = 86_400, int $reservation = 300): ReplayGuard
    {
        return new ReplayGuard($cache, new KeptLocks($this->locks), $lifetime, $reservation);
    }
}
