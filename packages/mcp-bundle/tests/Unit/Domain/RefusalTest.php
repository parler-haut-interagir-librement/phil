<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Domain;

use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Domain\Refusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Refusal::class)]
#[CoversClass(ToolCallRefused::class)]
final class RefusalTest extends TestCase
{
    /**
     * @return iterable<string, array{Refusal, string}>
     */
    public static function messages(): iterable
    {
        yield 'disabled' => [Refusal::Disabled, "This site's MCP server is turned off."];
        yield 'unauthenticated' => [Refusal::Unauthenticated, 'Calling a tool needs an API token of this site.'];
        yield 'missing scope' => [Refusal::MissingScope, 'The API token does not grant the tool "events.cancel".'];
        yield 'writes disabled' => [Refusal::WritesDisabled, 'The tool "events.cancel" changes the site, and this site only allows tools that read.'];
        yield 'rate limited' => [Refusal::RateLimited, 'Too many tool calls: wait before calling again.'];
        yield 'lethal trifecta' => [Refusal::LethalTrifecta, 'The tool "events.cancel" would let this session combine private data, outside text and a way to send data out; start a new session for it.'];
        yield 'lethal token' => [Refusal::LethalToken, 'Without a session, the API token could combine private data, outside text and the way the tool "events.cancel" sends data out; use a token with narrower scopes, or a client that keeps a session.'];
        yield 'approval required' => [Refusal::ApprovalRequired, 'The tool "events.cancel" changes the site and waits for a person to approve the call a1; call it again with the same arguments once approved.'];
        yield 'approval denied' => [Refusal::ApprovalDenied, 'A person refused the call a1 of the tool "events.cancel"; do not try it again.'];
    }

    #[DataProvider('messages')]
    public function testWhatTheAgentReads(Refusal $refusal, string $message): void
    {
        $refused = new ToolCallRefused($refusal, 'events.cancel', 'a1');

        self::assertSame($message, $refused->getMessage());
        self::assertSame($refusal, $refused->refusal);
        self::assertSame('events.cancel', $refused->toolName);
        self::assertSame('a1', $refused->approvalId);
    }

    public function testWithoutAnApproval(): void
    {
        $refused = new ToolCallRefused(Refusal::ApprovalRequired, 'events.cancel');

        self::assertNull($refused->approvalId);
        self::assertSame('The tool "events.cancel" changes the site and waits for a person to approve the call ; call it again with the same arguments once approved.', $refused->getMessage());
        self::assertSame('A person refused the call  of the tool "events.cancel"; do not try it again.', Refusal::ApprovalDenied->explain('events.cancel'));
    }
}
