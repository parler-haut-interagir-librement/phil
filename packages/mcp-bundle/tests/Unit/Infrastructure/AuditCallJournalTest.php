<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Domain\ToolAccess;
use Phil\McpBundle\Infrastructure\Audit\AuditCallJournal;
use Phil\McpBundle\Tests\Fixture\AuditRows;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use Phil\McpBundle\Tests\Fixture\JsonFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AuditCallJournal::class)]
final class AuditCallJournalTest extends TestCase
{
    private AuditRows $rows;

    private AuditCallJournal $journal;

    #[Override]
    protected function setUp(): void
    {
        $this->rows = new AuditRows();
        $this->journal = new AuditCallJournal(new AuditTrail($this->rows, new JsonFields(), new MockClock('2026-12-17 10:00 UTC')));
    }

    public function testAnAllowedCall(): void
    {
        $this->journal->allowed(ExampleTool::writing()->definition(), new Caller('api_token:t1', ['mcp']));

        $row = $this->row();
        self::assertSame('mcp', $row->segment);
        self::assertSame('mcp.call.allowed', $row->facts->action);
        self::assertSame('api_token:t1', $row->facts->actor);
        self::assertSame(['mcp_tool', 'events.cancel'], [$row->facts->subject?->type, $row->facts->subject?->id]);
        self::assertSame('{"access":"write","tool":"events.cancel"}', $row->payload);
    }

    public function testARefusedCallWithoutItsArguments(): void
    {
        $this->journal->refused(new ExampleTool()->definition(), new Caller('oauth:01HX7K', ['mcp']), Refusal::ApprovalRequired, 'a1b2');

        $row = $this->row();
        self::assertSame('mcp.call.refused', $row->facts->action);
        self::assertSame('oauth:01HX7K', $row->facts->actor);
        self::assertSame('{"approval":"a1b2","reason":"approval_required","tool":"events.list"}', $row->payload);
    }

    public function testARefusalNobodyAuthenticatedIsLeftToTheLog(): void
    {
        $this->journal->refused(new ExampleTool()->definition(), null, Refusal::Unauthenticated, null);

        self::assertSame([], $this->rows->rows);
    }

    public function testAnActorOrAToolTheTrailDoesNotIndexIsLeftOut(): void
    {
        $this->journal->allowed(new ExampleTool('_hidden', ToolAccess::Read)->definition(), new Caller('oauth:ana@example.com', ['mcp']));

        $row = $this->row();
        self::assertNull($row->facts->actor);
        self::assertNull($row->facts->subject);
    }

    public function testTheDecisionsOnTheApprovals(): void
    {
        $approved = $this->approval('a1');
        $approved->approve(new DateTimeImmutable('2026-12-17 10:01'));

        $denied = $this->approval('a2');
        $denied->deny(new DateTimeImmutable('2026-12-17 10:01'));

        $journal = new AuditCallJournal(new AuditTrail($this->rows, new JsonFields(), new MockClock('2026-12-17 10:00 UTC')), 'agents');
        $journal->decided($approved, 'ana');
        $journal->decided($denied, null);

        [$first, $second] = $this->rows->rows;
        self::assertSame(['agents', 'mcp.approval.approved', 'ana', 'mcp_approval', 'a1'], [$first->segment, $first->facts->action, $first->facts->actor, $first->facts->subject?->type, $first->facts->subject?->id]);
        self::assertSame('{"caller":"oauth:ana","page":true,"tool":"events.cancel"}', $first->payload);
        self::assertSame(['mcp.approval.denied', null, 'a2'], [$second->facts->action, $second->facts->actor, $second->facts->subject?->id]);
        self::assertSame('{"caller":"oauth:ana","page":false,"tool":"events.cancel"}', $second->payload);
    }

    private function approval(string $id): Approval
    {
        return new Approval($id, 'events.cancel', ['id' => 7], 'oauth:ana', new DateTimeImmutable('2026-12-17 10:00'), new DateTimeImmutable('2026-12-17 10:15'), owner: 'ana');
    }

    private function row(): AuditRow
    {
        self::assertCount(1, $this->rows->rows);

        return $this->rows->rows[0];
    }
}
