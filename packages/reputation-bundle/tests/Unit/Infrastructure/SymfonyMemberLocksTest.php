<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Infrastructure;

use LogicException;
use Phil\ReputationBundle\Infrastructure\Lock\SymfonyMemberLocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(SymfonyMemberLocks::class)]
final class SymfonyMemberLocksTest extends TestCase
{
    public function testTheLockIsHeldWhileTheWorkRunsAndReleasedEvenWhenItFails(): void
    {
        $factory = new LockFactory(new InMemoryStore());
        $locks = new SymfonyMemberLocks($factory);
        $free = static fn (string $member): bool => $factory->createLock('phil_reputation.member.'.hash('sha256', $member))->acquire();

        self::assertSame([false, true], $locks->synchronized('ada', static fn (): array => [$free('ada'), $free('bob')]));
        self::assertTrue($free('ada'));

        try {
            $locks->synchronized('ada', static fn (): never => throw new LogicException('Down'));
        } catch (LogicException) {
            self::assertTrue($free('ada'));
        }
    }

    /**
     * Two workers at once: the second waits instead of failing.
     */
    public function testAHeldLockIsWaitedForThenLastsTheTimeGiven(): void
    {
        $store = $this->createMock(PersistingStoreInterface::class);
        $attempts = 0;
        $store->method('save')->willReturnCallback(static function () use (&$attempts): void {
            if (++$attempts < 3) {
                throw new LockConflictedException();
            }
        });
        $store->expects(self::atLeastOnce())->method('putOffExpiration')->with(self::isInstanceOf(Key::class), 12.5);

        self::assertSame('done', new SymfonyMemberLocks(new LockFactory($store), 12.5)->synchronized('ada', static fn (): string => 'done'));
        self::assertSame(3, $attempts);
    }

    public function testThirtySecondsByDefault(): void
    {
        $store = $this->createMock(PersistingStoreInterface::class);
        $store->expects(self::atLeastOnce())->method('putOffExpiration')->with(self::isInstanceOf(Key::class), 30.0);
        new SymfonyMemberLocks(new LockFactory($store))->synchronized('ada', static fn (): null => null);
    }

    public function testWithoutAFactoryTheWorkRuns(): void
    {
        self::assertSame('done', new SymfonyMemberLocks(null)->synchronized('ada', static fn (): string => 'done'));
    }
}
