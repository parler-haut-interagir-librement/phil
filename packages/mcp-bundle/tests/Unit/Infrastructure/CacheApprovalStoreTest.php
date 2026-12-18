<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Approval\ApprovalStatus;
use Phil\McpBundle\Infrastructure\Cache\CacheApprovalStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CacheApprovalStore::class)]
final class CacheApprovalStoreTest extends TestCase
{
    private ArrayAdapter $pool;

    private MockClock $clock;

    private CacheApprovalStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-16 10:00:00');
        $this->pool = new ArrayAdapter(clock: $this->clock);
        $this->store = new CacheApprovalStore($this->pool, $this->clock);
    }

    public function testAnApprovalReadBackAsSaved(): void
    {
        $approval = $this->approval('a1');
        $approval->approve(new DateTimeImmutable('2026-12-16 10:02:03'));

        $this->store->save($approval);

        $found = $this->store->find('a1');

        self::assertNotNull($found);
        self::assertSame('a1', $found->id);
        self::assertSame('events.cancel', $found->toolName);
        self::assertSame(['id' => 7, 'reason' => 'é/ü'], $found->arguments);
        self::assertSame('api_token:t1', $found->callerId);
        self::assertEquals(new DateTimeImmutable('2026-12-16 10:00:00'), $found->requestedAt);
        self::assertEquals(new DateTimeImmutable('2026-12-16 10:15:00'), $found->expiresAt);
        self::assertSame(ApprovalStatus::Approved, $found->status());
        self::assertEquals(new DateTimeImmutable('2026-12-16 10:02:03'), $found->decidedAt());
        self::assertNull($found->owner);
    }

    public function testTheOwnerReadBack(): void
    {
        $this->store->save(new Approval('a1', 'events.cancel', [], 'oauth:ana', new DateTimeImmutable('2026-12-16 10:00:00'), new DateTimeImmutable('2026-12-16 10:15:00'), owner: 'ana'));

        self::assertSame('ana', $this->store->find('a1')?->owner);
    }

    public function testAnOwnerOfAnotherTypeIsNone(): void
    {
        $this->pool->save($this->pool->getItem('phil_mcp.approval.a1')->set([
            'id' => 'a1', 'tool' => 'events.cancel', 'arguments' => [], 'caller' => 'api_token:t1',
            'requested_at' => '2026-12-16T10:00:00+00:00', 'expires_at' => '2026-12-16T10:15:00+00:00',
            'status' => 'pending', 'decided_at' => null, 'owner' => 3,
        ]));

        self::assertSame('a1', $this->store->find('a1')?->id);
        self::assertNull($this->store->find('a1')->owner);
    }

    public function testAPendingApprovalHasNoDecision(): void
    {
        $this->store->save($this->approval('a1'));

        self::assertNull($this->store->find('a1')?->decidedAt());
        self::assertSame(ApprovalStatus::Pending, $this->store->find('a1')?->status());
    }

    public function testAllInTheOrderTheyWereAsked(): void
    {
        $this->store->save($this->approval('a1'));
        $this->store->save($this->approval('b2'));
        $this->store->save($this->approval('a1'));

        self::assertSame(['a1', 'b2'], array_map(static fn (Approval $approval): string => $approval->id, $this->store->all()));
        self::assertSame(['a1', 'b2'], $this->pool->getItem('phil_mcp.approvals')->get());
    }

    public function testNothingSaved(): void
    {
        self::assertSame([], $this->store->all());
        self::assertNull($this->store->find('a1'));
    }

    public function testAnExpiredApprovalIsGoneAndLeavesTheIndex(): void
    {
        $this->store->save($this->approval('a1', '10:05:00'));
        $this->store->save($this->approval('b2'));

        $this->clock->sleep(300);

        self::assertNull($this->store->find('a1'));
        self::assertSame(['b2'], array_map(static fn (Approval $approval): string => $approval->id, $this->store->all()));

        $this->store->save($this->approval('c3'));
        self::assertSame(['b2', 'c3'], $this->pool->getItem('phil_mcp.approvals')->get());
    }

    public function testTheItemExpiresWithTheApproval(): void
    {
        $this->store->save($this->approval('a1', '10:05:00'));

        $this->clock->sleep(299);
        self::assertTrue($this->pool->getItem('phil_mcp.approval.a1')->isHit());
        $this->clock->sleep(1);
        self::assertFalse($this->pool->getItem('phil_mcp.approval.a1')->isHit());
        self::assertTrue($this->pool->getItem('phil_mcp.approvals')->isHit());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function idsNotOfTheStore(): iterable
    {
        yield 'empty' => [''];
        yield 'a key of the pool' => ['phil_mcp.approvals'];
        yield 'capitals' => ['A1'];
        yield 'a character after' => ['a1-'];
        yield 'a trailing line feed' => ["a1\n"];
        yield 'too long' => [str_repeat('a', 65)];
    }

    #[DataProvider('idsNotOfTheStore')]
    public function testAnIdNotOfTheStore(string $id): void
    {
        $this->store->save($this->approval('a1'));
        $stored = $this->pool->getItem('phil_mcp.approval.a1')->get();
        $this->pool->save($this->pool->getItem('phil_mcp.approval.'.$id)->set($stored));

        self::assertNull($this->store->find($id));
    }

    public function testTheLongestId(): void
    {
        $id = str_repeat('f', 64);
        $this->store->save($this->approval($id));

        self::assertSame($id, $this->store->find($id)?->id);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadable(): iterable
    {
        $stored = [
            'id' => 'a1', 'tool' => 'events.cancel', 'arguments' => [], 'caller' => 'api_token:t1',
            'requested_at' => '2026-12-16T10:00:00+00:00', 'expires_at' => '2026-12-16T10:15:00+00:00',
            'status' => 'pending', 'decided_at' => null,
        ];

        yield 'not an array' => ['a1'];

        foreach (['id', 'tool', 'arguments', 'caller', 'requested_at', 'expires_at', 'status'] as $key) {
            yield 'no '.$key => [array_diff_key($stored, [$key => true])];
            yield 'a '.$key.' of another type' => [[$key => 3] + $stored];
        }

        yield 'an unknown status' => [['status' => 'maybe'] + $stored];
        yield 'an unreadable request time' => [['requested_at' => 'yesterday'] + $stored];
        yield 'an unreadable expiry' => [['expires_at' => 'soon'] + $stored];
        yield 'an unreadable decision time' => [['decided_at' => 'earlier'] + $stored];
    }

    #[DataProvider('unreadable')]
    public function testAnUnreadableApprovalIsNone(mixed $stored): void
    {
        $this->pool->save($this->pool->getItem('phil_mcp.approval.a1')->set($stored));
        $this->pool->save($this->pool->getItem('phil_mcp.approvals')->set(['a1']));

        self::assertNull($this->store->find('a1'));
        self::assertSame([], $this->store->all());
    }

    public function testADecisionTimeOfAnotherTypeIsNone(): void
    {
        $this->pool->save($this->pool->getItem('phil_mcp.approval.a1')->set([
            'id' => 'a1', 'tool' => 'events.cancel', 'arguments' => [], 'caller' => 'api_token:t1',
            'requested_at' => '2026-12-16T10:00:00+00:00', 'expires_at' => '2026-12-16T10:15:00+00:00',
            'status' => 'pending', 'decided_at' => 3,
        ]));

        self::assertNull($this->store->find('a1')?->decidedAt());
    }

    public function testAnIndexThatIsNotAList(): void
    {
        $this->store->save($this->approval('a1'));
        $this->pool->save($this->pool->getItem('phil_mcp.approvals')->set('a1'));

        self::assertSame([], $this->store->all());
    }

    public function testAnIndexWithAnIdOfAnotherType(): void
    {
        $this->store->save($this->approval('3'));
        $this->store->save($this->approval('a1'));

        $this->pool->save($this->pool->getItem('phil_mcp.approvals')->set(['a1', 3]));

        self::assertSame(['a1'], array_map(static fn (Approval $approval): string => $approval->id, $this->store->all()));
    }

    private function approval(string $id, string $expires = '10:15:00'): Approval
    {
        return new Approval($id, 'events.cancel', ['id' => 7, 'reason' => 'é/ü'], 'api_token:t1', new DateTimeImmutable('2026-12-16 10:00:00'), new DateTimeImmutable('2026-12-16 '.$expires));
    }
}
