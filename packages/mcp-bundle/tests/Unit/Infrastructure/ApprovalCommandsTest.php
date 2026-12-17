<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Domain\Approval\ApprovalStatus;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Infrastructure\Console\DecideApprovalCommand;
use Phil\McpBundle\Infrastructure\Console\ListApprovalsCommand;
use Phil\McpBundle\Tests\Fixture\CountingLock;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use Phil\McpBundle\Tests\Fixture\InMemoryApprovalStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ListApprovalsCommand::class)]
#[CoversClass(DecideApprovalCommand::class)]
final class ApprovalCommandsTest extends TestCase
{
    private InMemoryApprovalStore $store;

    private Approvals $approvals;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryApprovalStore();
        $this->approvals = new Approvals($this->store, new CountingLock(), new MockClock('2026-12-16 10:00:00+00:00'));
    }

    public function testTheirNames(): void
    {
        self::assertSame('phil:mcp:approvals', new ListApprovalsCommand($this->approvals)->getName());
        self::assertSame('phil:mcp:approve', new DecideApprovalCommand($this->approvals)->getName());
    }

    public function testNothingWaits(): void
    {
        $tester = new CommandTester(new ListApprovalsCommand($this->approvals));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("No MCP tool call waits for approval.\n", $tester->getDisplay());
    }

    public function testTheCallsWaitingWithTheirArgumentsEscaped(): void
    {
        $first = $this->ask(['subject' => '<error>Hi</error> é/1', 'bell' => "\x07"]);
        $tester = new CommandTester(new ListApprovalsCommand($this->approvals));

        self::assertSame(Command::SUCCESS, $tester->execute([], ['decorated' => true]));
        self::assertSame(
            $first.'  events.cancel by api_token:t1, until 2026-12-16T10:15:00+00:00'."\n"
            .'    {"subject":"<error>Hi</error> é/1","bell":"\u0007"}'."\n",
            $tester->getDisplay(),
        );
    }

    public function testApproving(): void
    {
        $id = $this->ask(['id' => 7]);
        $tester = new CommandTester(new DecideApprovalCommand($this->approvals));

        self::assertSame(Command::SUCCESS, $tester->execute(['id' => $id]));
        self::assertSame(\sprintf("Approved %s: events.cancel by api_token:t1.\n", $id), $tester->getDisplay());
        self::assertSame(ApprovalStatus::Approved, $this->store->find($id)?->status());
    }

    public function testDenying(): void
    {
        $id = $this->ask(['id' => 7]);
        $tester = new CommandTester(new DecideApprovalCommand($this->approvals));

        self::assertSame(Command::SUCCESS, $tester->execute(['id' => $id, '--deny' => true]));
        self::assertSame(\sprintf("Denied %s: events.cancel by api_token:t1.\n", $id), $tester->getDisplay());
        self::assertSame(ApprovalStatus::Denied, $this->store->find($id)?->status());
    }

    public function testAnApprovalThatDoesNotWait(): void
    {
        $tester = new CommandTester(new DecideApprovalCommand($this->approvals));

        self::assertSame(Command::FAILURE, $tester->execute(['id' => 'nope']));
        self::assertSame("No approval \"nope\" is waiting: it was never asked, or it expired.\n", $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function ask(array $arguments): string
    {
        try {
            $this->approvals->settle(ExampleTool::writing()->definition(), $arguments, new Caller('api_token:t1', []));
        } catch (ToolCallRefused $toolCallRefused) {
            return (string) $toolCallRefused->approvalId;
        }

        self::fail('No approval was asked.');
    }
}
