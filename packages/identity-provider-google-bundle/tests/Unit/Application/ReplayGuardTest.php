<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Unit\Application;

use Phil\IdentityProviderGoogleBundle\Application\Exception\StateNotKept;
use Phil\IdentityProviderGoogleBundle\Application\ReplayGuard;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\KeptLocks;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\RefusingPool;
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

    public function testATokenIsReservedOnceAndKnownOnceCompleted(): void
    {
        $guard = $this->guard(new ArrayAdapter());

        self::assertFalse($guard->isKnown('issuer', 'id'));
        self::assertTrue($guard->reserve('issuer', 'id'));
        self::assertTrue($guard->isKnown('issuer', 'id'), 'A reserved token is known.');
        self::assertFalse($guard->reserve('issuer', 'id'), 'A token being acted on is not reserved again.');
        $guard->complete('issuer', 'id');
        self::assertFalse($guard->reserve('issuer', 'id'), 'Nor once acted on.');
        self::assertTrue($guard->reserve('issuer', 'other'));
        self::assertTrue($guard->reserve('other', 'id'));
        self::assertTrue($guard->reserve('issuerid', ''));
    }

    public function testATokenAnotherDeliveryIsReservingIsNotReserved(): void
    {
        $cache = new ArrayAdapter();
        $other = new LockFactory($this->locks)->createLock('phil_idp_google.set.'.hash('xxh128', "issuer\0id"));
        self::assertTrue($other->acquire());

        self::assertFalse($this->guard($cache)->reserve('issuer', 'id'), 'The same token, at the same time, on another server.');
        self::assertSame([], $cache->getValues(), 'Nothing is written.');
        self::assertTrue($other->isAcquired());

        $other->release();
        self::assertTrue($this->guard($cache)->reserve('issuer', 'id'));
    }

    public function testTheLockIsReleasedWhateverTheOutcome(): void
    {
        $key = 'phil_idp_google.set.'.hash('xxh128', "issuer\0id");
        $probe = new LockFactory($this->locks);
        $guard = $this->guard(new ArrayAdapter());

        $guard->reserve('issuer', 'id');
        self::assertTrue($probe->createLock($key)->acquire(), 'Released once reserved.');
        $probe->createLock($key)->release();

        $guard->reserve('issuer', 'id');
        $lock = $probe->createLock($key);
        self::assertTrue($lock->acquire(), 'Released once refused.');
        $lock->release();

        try {
            $this->guard(new RefusingPool())->reserve('issuer', 'id');
            self::fail('A reservation not written fails.');
        } catch (StateNotKept) {
            self::assertTrue($probe->createLock($key)->acquire(), 'Released once failed.');
        }
    }

    public function testAReservationThePoolDoesNotSaveThrows(): void
    {
        $this->expectExceptionObject(StateNotKept::token());
        $this->guard(new RefusingPool())->reserve('issuer', 'id');
    }

    public function testAMarkThePoolDoesNotSaveThrows(): void
    {
        $guard = $this->guard(new RefusingPool(saves: 1));
        self::assertTrue($guard->reserve('issuer', 'id'));

        $this->expectExceptionObject(StateNotKept::token());
        $guard->complete('issuer', 'id');
    }

    public function testAReleasedTokenIsReservedAgain(): void
    {
        $guard = $this->guard(new ArrayAdapter());
        $guard->reserve('issuer', 'id');
        $guard->release('issuer', 'id');

        self::assertFalse($guard->isKnown('issuer', 'id'));
        self::assertTrue($guard->reserve('issuer', 'id'));
    }

    public function testAReservationEndsAfterItsMinutes(): void
    {
        $clock = new MockClock();
        $guard = $this->guard(new ArrayAdapter(clock: $clock), reservation: 30);
        $guard->reserve('issuer', 'id');

        $clock->sleep(29);
        self::assertFalse($guard->reserve('issuer', 'id'));
        $clock->sleep(2);
        self::assertTrue($guard->reserve('issuer', 'id'), 'A delivery that died halfway is retried.');
    }

    public function testTheDefaultReservationIsFiveMinutes(): void
    {
        $clock = new MockClock();
        $guard = new ReplayGuard(new ArrayAdapter(clock: $clock), new LockFactory($this->locks));
        $guard->reserve('issuer', 'id');

        $clock->sleep(299);
        self::assertTrue($guard->isKnown('issuer', 'id'));
        $clock->sleep(1);
        self::assertFalse($guard->isKnown('issuer', 'id'));
    }

    public function testATokenIsForgottenAfterTheLifetime(): void
    {
        $clock = new MockClock();
        $guard = $this->guard(new ArrayAdapter(clock: $clock), 60);
        $guard->reserve('issuer', 'id');
        $guard->complete('issuer', 'id');

        $clock->sleep(59);
        self::assertTrue($guard->isKnown('issuer', 'id'));
        $clock->sleep(2);
        self::assertFalse($guard->isKnown('issuer', 'id'));
    }

    public function testTheDefaultLifetimeIsAWeek(): void
    {
        $clock = new MockClock();
        $guard = new ReplayGuard(new ArrayAdapter(clock: $clock), new LockFactory($this->locks));
        $guard->reserve('issuer', 'id');
        $guard->complete('issuer', 'id');

        $clock->sleep(604_799);
        self::assertTrue($guard->isKnown('issuer', 'id'));
        $clock->sleep(1);
        self::assertFalse($guard->isKnown('issuer', 'id'));
    }

    public function testTheKeyOfATokenStartsWithThePrefix(): void
    {
        $cache = new ArrayAdapter();
        $this->guard($cache)->reserve('a', 'b');

        self::assertSame(['phil_idp_google.set.'.hash('xxh128', "a\0b")], array_keys($cache->getValues()));
    }

    public function testTheStableIdentifierOfAToken(): void
    {
        self::assertSame(hash('sha256', "a\0b"), ReplayGuard::tokenId('a', 'b'));
        self::assertNotSame(ReplayGuard::tokenId('a', 'b'), ReplayGuard::tokenId('ab', ''));
    }

    public function testTheMessagesOfAStateNotKept(): void
    {
        self::assertSame('The hold of the subject could not be written.', StateNotKept::hold()->getMessage());
        self::assertSame('The release of the subject could not be written.', StateNotKept::release()->getMessage());
        self::assertSame('The security event token could not be marked as received.', StateNotKept::token()->getMessage());
    }

    private function guard(ArrayAdapter $cache, int $lifetime = 604_800, int $reservation = 300): ReplayGuard
    {
        return new ReplayGuard($cache, new KeptLocks($this->locks), $lifetime, $reservation);
    }
}
