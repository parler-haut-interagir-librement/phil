<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Application;

use Override;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Application\ToolCallGuard;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Domain\Exposure;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Domain\SessionExposures;
use Phil\McpBundle\Domain\ToolAccess;
use Phil\McpBundle\Tests\Fixture\CountingLimiter;
use Phil\McpBundle\Tests\Fixture\CountingLock;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use Phil\McpBundle\Tests\Fixture\InMemoryApprovalStore;
use Phil\McpBundle\Tests\Fixture\RecordingJournal;
use Phil\McpBundle\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ToolCallGuard::class)]
final class ToolCallGuardTest extends TestCase
{
    private CountingLimiter $limiter;

    private InMemoryApprovalStore $store;

    private Approvals $approvals;

    private RecordingLogger $logger;

    #[Override]
    protected function setUp(): void
    {
        $this->limiter = new CountingLimiter();
        $this->store = new InMemoryApprovalStore();
        $this->approvals = new Approvals($this->store, new CountingLock(), new MockClock('2026-12-16 10:00:00'));
        $this->logger = new RecordingLogger();
    }

    public function testOffByDefault(): void
    {
        $guard = new ToolCallGuard($this->limiter, $this->approvals);

        self::assertSame(Refusal::Disabled, $this->refusal($guard, new ExampleTool(), $this->caller('mcp', 'events:read')));
        self::assertSame([], $this->limiter->consumed);
    }

    public function testReadOnlyAndNoTrifectaByDefault(): void
    {
        $guard = new ToolCallGuard($this->limiter, $this->approvals, true);

        self::assertSame(Refusal::WritesDisabled, $this->refusal($guard, ExampleTool::writing(), $this->caller('mcp', 'events:write')));
        self::assertSame(Refusal::LethalTrifecta, $this->refusal($guard, new ExampleTool('inbox.forward', ToolAccess::Read, Exposure::cases(), 'inbox'), $this->caller('mcp', 'inbox')));
    }

    public function testAReadAllowedAndLogged(): void
    {
        $tool = new ExampleTool(exposures: [Exposure::PrivateData]);
        $after = $this->guard()->authorize($tool->definition(), ['id' => 7], $this->caller('mcp', 'events:read'), SessionExposures::none()->with([Exposure::OutsideText]));

        self::assertSame(['private_data', 'outside_text'], $after->toStored());
        self::assertSame(['api_token:t1'], $this->limiter->consumed);
        self::assertSame([['level' => LogLevel::INFO, 'message' => 'MCP tool call allowed.', 'context' => ['tool' => 'events.list', 'caller' => 'api_token:t1', 'access' => 'read']]], $this->logger->records);
    }

    public function testNobodyAuthenticated(): void
    {
        self::assertSame(Refusal::Unauthenticated, $this->refusal($this->guard(), new ExampleTool(), null));
        self::assertSame([['level' => LogLevel::WARNING, 'message' => 'MCP tool call refused: {reason}.', 'context' => ['tool' => 'events.list', 'caller' => null, 'reason' => 'unauthenticated', 'approval' => null]]], $this->logger->records);
    }

    public function testTheTokenNeedsTheScopeOfTheServer(): void
    {
        self::assertSame(Refusal::MissingScope, $this->refusal($this->guard(), new ExampleTool(), $this->caller('events:read')));
        self::assertSame([], $this->limiter->consumed);
    }

    public function testTheTokenNeedsTheScopeOfTheTool(): void
    {
        self::assertSame(Refusal::MissingScope, $this->refusal($this->guard(), new ExampleTool(), $this->caller('mcp', 'events:write')));
    }

    public function testTheScopeOfTheServerIsConfigured(): void
    {
        $guard = new ToolCallGuard($this->limiter, $this->approvals, true, 'agents');

        self::assertSame(Refusal::MissingScope, $this->refusal($guard, new ExampleTool(), $this->caller('mcp', 'events:read')));
        $guard->authorize(new ExampleTool()->definition(), [], $this->caller('agents', 'events:read'), SessionExposures::none());
        self::assertSame(['api_token:t1'], $this->limiter->consumed);
    }

    public function testReadOnlyByDefault(): void
    {
        self::assertSame(Refusal::WritesDisabled, $this->refusal($this->guard(), ExampleTool::writing(), $this->caller('mcp', 'events:write')));
        self::assertSame([], $this->limiter->consumed);
        self::assertSame([], $this->store->approvals);
    }

    public function testOverTheLimit(): void
    {
        $this->limiter = new CountingLimiter(1);
        $caller = $this->caller('mcp', 'events:read');
        $this->guard()->authorize(new ExampleTool()->definition(), [], $caller, SessionExposures::none());

        self::assertSame(Refusal::RateLimited, $this->refusal($this->guard(), new ExampleTool(), $caller));
    }

    public function testTheCallThatCompletesTheLethalTrifecta(): void
    {
        $session = SessionExposures::none()->with([Exposure::PrivateData, Exposure::OutsideText]);
        $tool = new ExampleTool('web.post', ToolAccess::Read, [Exposure::Exfiltration], 'web:post');

        self::assertSame(Refusal::LethalTrifecta, $this->refusal($this->guard(), $tool, $this->caller('mcp', 'web:post'), $session));
    }

    public function testATrifectaInOneTool(): void
    {
        $tool = new ExampleTool('inbox.forward', ToolAccess::Read, Exposure::cases(), 'inbox');

        self::assertSame(Refusal::LethalTrifecta, $this->refusal($this->guard(), $tool, $this->caller('mcp', 'inbox')));
    }

    public function testTheTrifectaAllowedOnPurpose(): void
    {
        $guard = new ToolCallGuard($this->limiter, $this->approvals, true, lethalTrifectaAllowed: true);
        $tool = new ExampleTool('inbox.forward', ToolAccess::Read, Exposure::cases(), 'inbox');

        self::assertTrue($guard->authorize($tool->definition(), [], $this->caller('mcp', 'inbox'), SessionExposures::none())->isLethal());
    }

    public function testAWriteWaitsForAPerson(): void
    {
        $guard = $this->guard(writes: true);
        $caller = $this->caller('mcp', 'events:write');
        $tool = ExampleTool::writing();

        try {
            $guard->authorize($tool->definition(), ['id' => 7], $caller, SessionExposures::none());
            self::fail('A write ran without approval.');
        } catch (ToolCallRefused $toolCallRefused) {
            self::assertSame(Refusal::ApprovalRequired, $toolCallRefused->refusal);
            self::assertSame('approval_required', $this->logger->records[0]['context']['reason']);
            self::assertSame($toolCallRefused->approvalId, $this->logger->records[0]['context']['approval']);
        }

        $this->approvals->approve((string) $toolCallRefused->approvalId);

        self::assertSame([], $guard->authorize($tool->definition(), ['id' => 7], $caller, SessionExposures::none())->toStored());
        self::assertSame('write', $this->logger->records[1]['context']['access']);
    }

    public function testEveryDecisionInTheJournal(): void
    {
        $journal = new RecordingJournal();
        $guard = new ToolCallGuard($this->limiter, $this->approvals, true, 'mcp', true, false, null, $journal);
        $guard->authorize(new ExampleTool()->definition(), [], $this->caller('mcp', 'events:read'), SessionExposures::none());
        $this->refusal($guard, new ExampleTool(), null);

        try {
            $guard->authorize(ExampleTool::writing()->definition(), ['id' => 7], $this->caller('mcp', 'events:write'), SessionExposures::none());
            self::fail('A write ran without approval.');
        } catch (ToolCallRefused $toolCallRefused) {
            self::assertSame([
                'allowed events.list api_token:t1',
                'refused events.list - unauthenticated -',
                \sprintf('refused events.cancel api_token:t1 approval_required %s', $toolCallRefused->approvalId),
            ], $journal->entries);
        }
    }

    private function guard(bool $writes = false): ToolCallGuard
    {
        return new ToolCallGuard($this->limiter, $this->approvals, true, 'mcp', $writes, false, $this->logger);
    }

    private function caller(string ...$scopes): Caller
    {
        return new Caller('api_token:t1', array_values($scopes));
    }

    private function refusal(ToolCallGuard $guard, ExampleTool $tool, ?Caller $caller, ?SessionExposures $session = null): Refusal
    {
        try {
            $guard->authorize($tool->definition(), [], $caller, $session ?? SessionExposures::none());
        } catch (ToolCallRefused $toolCallRefused) {
            return $toolCallRefused->refusal;
        }

        self::fail('The call was allowed.');
    }
}
