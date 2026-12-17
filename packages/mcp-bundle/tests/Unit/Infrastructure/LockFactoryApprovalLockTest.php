<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\McpBundle\Infrastructure\Lock\LockFactoryApprovalLock;
use Phil\McpBundle\Tests\Fixture\BusyOnceStore;
use Phil\McpBundle\Tests\Fixture\RecordingLockFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(LockFactoryApprovalLock::class)]
final class LockFactoryApprovalLockTest extends TestCase
{
    private InMemoryStore $store;

    private RecordingLockFactory $factory;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryStore();
        $this->factory = new RecordingLockFactory($this->store);
    }

    public function testTheWorkRunsHoldingTheLockThenReleasesIt(): void
    {
        $result = new LockFactoryApprovalLock($this->factory)->hold(function (): string {
            self::assertFalse($this->free());

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertTrue($this->free());
        self::assertSame([['phil_mcp.approvals', 30.0, false]], $this->factory->created);
    }

    public function testItWaitsForTheLockAnotherProcessHolds(): void
    {
        $busy = new BusyOnceStore($this->store);

        $result = new LockFactoryApprovalLock(new LockFactory($busy))->hold(function (): string {
            self::assertFalse($this->free());

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertSame(2, $busy->conflicts);
        self::assertTrue($this->free());
    }

    public function testTheLockIsReleasedWhenTheWorkFails(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('refused');

        try {
            new LockFactoryApprovalLock($this->factory)->hold(static fn (): never => throw new RuntimeException('refused'));
        } finally {
            self::assertTrue($this->free());
        }
    }

    public function testItsTtl(): void
    {
        new LockFactoryApprovalLock($this->factory, 12.5)->hold(static fn (): null => null);

        self::assertSame([['phil_mcp.approvals', 12.5, false]], $this->factory->created);
    }

    /**
     * Whether another process could take the lock now.
     */
    private function free(): bool
    {
        $other = new LockFactory($this->store)->createLock(LockFactoryApprovalLock::RESOURCE, null, false);

        if (!$other->acquire()) {
            return false;
        }

        $other->release();

        return true;
    }
}
