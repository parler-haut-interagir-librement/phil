<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Application\Exception\UnknownApproval;
use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Approval\ApprovalStatus;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Tests\Fixture\CountingLock;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use Phil\McpBundle\Tests\Fixture\InMemoryApprovalStore;
use Phil\McpBundle\Tests\Fixture\RecordingJournal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Approvals::class)]
#[CoversClass(UnknownApproval::class)]
final class ApprovalsTest extends TestCase
{
    private InMemoryApprovalStore $store;

    private CountingLock $lock;

    private RecordingJournal $journal;

    private MockClock $clock;

    private Approvals $approvals;

    #[Override]
    protected function setUp(): void
    {
        $this->lock = new CountingLock();
        $this->store = new InMemoryApprovalStore($this->lock);
        $this->clock = new MockClock('2026-12-16 10:00:00');
        $this->journal = new RecordingJournal();
        $this->approvals = new Approvals($this->store, $this->lock, $this->clock, 600, $this->journal);
    }

    public function testTheFirstCallAsksForAnApprovalAndIsRefused(): void
    {
        $refused = $this->settle(['id' => 7]);

        self::assertSame(Refusal::ApprovalRequired, $refused->refusal);
        self::assertNotNull($refused->approvalId);
        self::assertMatchesRegularExpression('/^[0-9a-f]{20}$/D', $refused->approvalId);

        $approval = $this->store->find($refused->approvalId);
        self::assertNotNull($approval);
        self::assertSame('events.cancel', $approval->toolName);
        self::assertSame(['id' => 7], $approval->arguments);
        self::assertSame('api_token:t1', $approval->callerId);
        self::assertEquals(new DateTimeImmutable('2026-12-16 10:00:00'), $approval->requestedAt);
        self::assertEquals(new DateTimeImmutable('2026-12-16 10:10:00'), $approval->expiresAt);
        self::assertSame([$approval->id], array_map(static fn (Approval $pending): string => $pending->id, $this->approvals->pending()));
    }

    public function testTheSameCallWaitsForTheSameApproval(): void
    {
        $first = $this->settle(['id' => 7]);
        $this->clock->sleep(60);
        $again = $this->settle(['id' => 7]);

        self::assertSame(Refusal::ApprovalRequired, $again->refusal);
        self::assertSame($first->approvalId, $again->approvalId);
        self::assertCount(1, $this->store->approvals);
    }

    public function testApprovedTheCallRunsOnceThenAsksAgain(): void
    {
        $id = (string) $this->settle(['id' => 7])->approvalId;
        $approved = $this->approvals->approve($id);

        self::assertSame(ApprovalStatus::Approved, $approved->status());
        self::assertSame(ApprovalStatus::Approved, $this->store->find($id)?->status());
        self::assertSame([], $this->approvals->pending());

        $this->approvals->settle(ExampleTool::writing()->definition(), ['id' => 7], $this->caller());
        self::assertSame(ApprovalStatus::Used, $this->store->find($id)?->status());

        $next = $this->settle(['id' => 7]);
        self::assertSame(Refusal::ApprovalRequired, $next->refusal);
        self::assertNotSame($id, $next->approvalId);
    }

    public function testAnApprovalIsForItsArgumentsAndItsCaller(): void
    {
        $id = (string) $this->settle(['id' => 7])->approvalId;
        $this->approvals->approve($id);

        self::assertNotSame($id, $this->settle(['id' => 8])->approvalId);
        self::assertNotSame($id, $this->settle(['id' => 7], new Caller('api_token:t2', []))->approvalId);
        self::assertSame(ApprovalStatus::Approved, $this->store->find($id)?->status());
    }

    public function testTheApprovalOfTheCallAmongOthers(): void
    {
        $other = (string) $this->settle(['id' => 8])->approvalId;
        $id = (string) $this->settle(['id' => 7])->approvalId;
        $this->approvals->approve($id);

        $this->approvals->settle(ExampleTool::writing()->definition(), ['id' => 7], $this->caller());

        self::assertSame(ApprovalStatus::Used, $this->store->find($id)?->status());
        self::assertSame(ApprovalStatus::Pending, $this->store->find($other)?->status());
    }

    public function testThePendingOnesAreAList(): void
    {
        $this->approvals->approve((string) $this->settle(['id' => 7])->approvalId);
        $waiting = (string) $this->settle(['id' => 8])->approvalId;

        self::assertSame([$waiting], array_map(static fn (Approval $pending): string => $pending->id, $this->approvals->pending()));
    }

    public function testDeniedTheCallIsRefusedForGood(): void
    {
        $id = (string) $this->settle(['id' => 7])->approvalId;
        $denied = $this->approvals->deny($id);

        self::assertSame(ApprovalStatus::Denied, $denied->status());
        self::assertSame(ApprovalStatus::Denied, $this->store->find($id)?->status());

        $refused = $this->settle(['id' => 7]);
        self::assertSame(Refusal::ApprovalDenied, $refused->refusal);
        self::assertSame($id, $refused->approvalId);
    }

    public function testAnExpiredApprovalIsAskedAgain(): void
    {
        $id = (string) $this->settle(['id' => 7])->approvalId;
        $this->approvals->approve($id);
        $this->clock->sleep(600);

        self::assertNotSame($id, $this->settle(['id' => 7])->approvalId);
    }

    public function testAnExpiredApprovalNoLongerWaits(): void
    {
        $id = (string) $this->settle(['id' => 7])->approvalId;
        $this->clock->sleep(599);
        self::assertCount(1, $this->approvals->pending());
        $this->clock->sleep(1);

        self::assertSame([], $this->approvals->pending());
        $this->expectException(UnknownApproval::class);
        $this->expectExceptionMessageIs(\sprintf('No approval "%s" is waiting: it was never asked, or it expired.', $id));

        $this->approvals->approve($id);
    }

    public function testAnUnknownApproval(): void
    {
        $this->expectException(UnknownApproval::class);
        $this->expectExceptionMessageIs('No approval "nope" is waiting: it was never asked, or it expired.');

        $this->approvals->deny('nope');
    }

    public function testADecisionIsNotTakenBack(): void
    {
        $id = (string) $this->settle(['id' => 7])->approvalId;
        $this->approvals->deny($id);
        $saves = $this->store->saves;

        try {
            $this->approvals->approve($id);
            self::fail('A denied approval was approved.');
        } catch (UnknownApproval) {
            self::assertSame($saves, $this->store->saves);
            self::assertSame(ApprovalStatus::Denied, $this->store->find($id)?->status());
        }
    }

    public function testTheDefaultWaitIsAQuarterOfAnHour(): void
    {
        $approvals = new Approvals($this->store, $this->lock, $this->clock);

        try {
            $approvals->settle(ExampleTool::writing()->definition(), [], $this->caller());
        } catch (ToolCallRefused $toolCallRefused) {
            self::assertEquals(new DateTimeImmutable('2026-12-16 10:15:00'), $this->store->find((string) $toolCallRefused->approvalId)?->expiresAt);
        }
    }

    public function testEveryUseAndDecisionHoldsTheLock(): void
    {
        $id = (string) $this->settle(['id' => 7])->approvalId;
        self::assertSame(1, $this->lock->holds);

        $this->approvals->approve($id);
        self::assertSame(2, $this->lock->holds);

        $this->approvals->settle(ExampleTool::writing()->definition(), ['id' => 7], $this->caller());
        self::assertSame(3, $this->lock->holds);

        $this->approvals->deny((string) $this->settle(['id' => 8])->approvalId);
        self::assertSame(5, $this->lock->holds);
        self::assertSame(5, $this->store->saves);
        self::assertSame(0, $this->store->unlockedSaves);
    }

    public function testTheOwnerOfTheTokenIsKeptAndSeesTheirs(): void
    {
        $this->settle(['id' => 7], new Caller('api_token:t9', ['mcp'], 'bob'));
        $ana = (string) $this->settle(['id' => 7], new Caller('oauth:ana', ['mcp'], 'ana'))->approvalId;
        $this->settle(['id' => 7], new Caller('local', ['mcp']));

        self::assertSame('ana', $this->store->find($ana)?->owner);
        self::assertSame([$ana], array_map(static fn (Approval $pending): string => $pending->id, $this->approvals->pendingFor('ana')));
        self::assertSame([], $this->approvals->pendingFor(''));
        self::assertSame([], $this->approvals->pendingFor('carl'));
        self::assertCount(3, $this->approvals->pending());
    }

    public function testOnlyTheOwnerDecidesOnThePage(): void
    {
        $id = (string) $this->settle(['id' => 7], new Caller('oauth:ana', ['mcp'], 'ana'))->approvalId;
        $saves = $this->store->saves;

        foreach ([fn (): Approval => $this->approvals->approve($id, 'bob'), fn (): Approval => $this->approvals->deny($id, 'bob')] as $decide) {
            try {
                $decide();
                self::fail('Another owner decided.');
            } catch (UnknownApproval) {
                self::assertSame($saves, $this->store->saves);
            }
        }

        self::assertSame(ApprovalStatus::Approved, $this->approvals->approve($id, 'ana')->status());
        self::assertSame([\sprintf('decided %s approved ana', $id)], $this->journal->entries);
    }

    public function testTheOwnerDenies(): void
    {
        $id = (string) $this->settle(['id' => 7], new Caller('oauth:ana', ['mcp'], 'ana'))->approvalId;

        self::assertSame(ApprovalStatus::Denied, $this->approvals->deny($id, 'ana')->status());
        self::assertSame(ApprovalStatus::Denied, $this->store->find($id)?->status());
    }

    public function testDecisionsWithoutAJournal(): void
    {
        $approvals = new Approvals($this->store, $this->lock, $this->clock);
        $id = (string) $this->settle(['id' => 7])->approvalId;

        self::assertSame(ApprovalStatus::Approved, $approvals->approve($id)->status());
        self::assertSame([], $this->journal->entries);
    }

    public function testTheOperatorsDecisionsInTheJournal(): void
    {
        $approved = (string) $this->settle(['id' => 7])->approvalId;
        $denied = (string) $this->settle(['id' => 8])->approvalId;
        $this->approvals->approve($approved);
        $this->approvals->deny($denied);

        try {
            $this->approvals->deny($denied);
        } catch (UnknownApproval) {
        }

        self::assertSame([\sprintf('decided %s approved -', $approved), \sprintf('decided %s denied -', $denied)], $this->journal->entries);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function settle(array $arguments, ?Caller $caller = null): ToolCallRefused
    {
        try {
            $this->approvals->settle(ExampleTool::writing()->definition(), $arguments, $caller ?? $this->caller());
        } catch (ToolCallRefused $toolCallRefused) {
            return $toolCallRefused;
        }

        self::fail('The call ran without an approval.');
    }

    private function caller(): Caller
    {
        return new Caller('api_token:t1', ['mcp', 'events:write']);
    }

    public function testAnApprovalWaitsItsLengthWhenTheClocksGoBack(): void
    {
        $clock = new MockClock('2026-11-01 01:55:00', 'America/Toronto');
        $this->approvals = new Approvals($this->store, $this->lock, $clock, 600, $this->journal);
        $this->settle(['id' => 7]);

        self::assertSame([$clock->now()->getTimestamp() + 600], array_map(static fn (Approval $pending): int => $pending->expiresAt->getTimestamp(), $this->approvals->pending()));
    }
}
