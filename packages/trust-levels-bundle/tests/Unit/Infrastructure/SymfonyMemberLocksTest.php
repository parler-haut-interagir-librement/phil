<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use Phil\TrustLevelsBundle\Infrastructure\Lock\SymfonyMemberLocks;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\AutoReleaseSpyLockFactory;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\FailingWork;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\RecordingLockStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(SymfonyMemberLocks::class)]
final class SymfonyMemberLocksTest extends TestCase
{
    public function testTheWorkRunsWhileTheMembersLockIsHeld(): void
    {
        $factory = new LockFactory(new InMemoryStore());
        $locks = new SymfonyMemberLocks($factory);
        $resource = SymfonyMemberLocks::PREFIX.hash('xxh128', 'member-1');

        $held = $locks->synchronized('member-1', static fn (): bool => !$factory->createLock($resource)->acquire());

        self::assertTrue($held);
        self::assertTrue($factory->createLock($resource)->acquire(), 'The lock is released once the work ends.');
    }

    public function testTheLockIsReleasedWhenTheWorkFails(): void
    {
        $factory = new LockFactory(new InMemoryStore());
        $locks = new SymfonyMemberLocks($factory);

        try {
            $locks->synchronized('member-1', new FailingWork()(...));
            self::fail('The failure was swallowed.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Failed', $runtimeException->getMessage());
        }

        self::assertTrue($factory->createLock(SymfonyMemberLocks::PREFIX.hash('xxh128', 'member-1'))->acquire());
    }

    public function testEachMemberHasTheirOwnLockNamedByAHashAndTheConfiguredLifetime(): void
    {
        $store = new RecordingLockStore();
        $locks = new SymfonyMemberLocks(new LockFactory($store), 12.0);

        self::assertSame(42, $locks->synchronized('member-1', static fn (): int => 42));
        $locks->synchronized('member-2', static fn (): null => null);

        self::assertSame([
            ['phil_trust_levels.member.'.hash('xxh128', 'member-1'), 12.0],
            ['phil_trust_levels.member.'.hash('xxh128', 'member-2'), 12.0],
        ], $store->keys);
    }

    public function testTheDefaultLifetimeIsThirtySeconds(): void
    {
        $store = new RecordingLockStore();

        new SymfonyMemberLocks(new LockFactory($store))->synchronized('member-1', static fn (): null => null);

        self::assertSame(30.0, $store->keys[0][1]);
    }

    public function testTheLockIsWaitedForWhenAnotherProcessHoldsIt(): void
    {
        $store = new RecordingLockStore();
        $store->conflicts = 2;

        $held = new SymfonyMemberLocks(new LockFactory($store))->synchronized('member-1', static fn (): int => $store->heldCount());

        self::assertSame(1, $held);
        self::assertSame(0, $store->conflicts);
    }

    public function testTheLockIsReleasedByTheReleaseNotByItsDestruction(): void
    {
        $store = new RecordingLockStore();

        new SymfonyMemberLocks(new LockFactory($store))->synchronized('member-1', static fn (): null => null);

        self::assertSame(0, $store->heldCount());
        self::assertSame(1, $store->deletes);
    }

    public function testTheLockDoesNotReleaseItselfWhenItIsDestroyed(): void
    {
        $factory = new AutoReleaseSpyLockFactory(new RecordingLockStore());

        new SymfonyMemberLocks($factory)->synchronized('member-1', static fn (): null => null);

        self::assertFalse($factory->autoRelease);
    }
}
