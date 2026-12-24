<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use Mcp\Capability\Registry;
use Mcp\Capability\Registry\ReferenceHandler;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server;
use Mcp\Server\Handler\Request\CallToolHandler;
use Mcp\Server\Session\InMemorySessionStore;
use Mcp\Server\Session\Session;
use Override;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Application\Contract\SiteTool;
use Phil\McpBundle\Application\ToolCallGuard;
use Phil\McpBundle\Application\ToolCatalogue;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Domain\Exposure;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Domain\ToolAccess;
use Phil\McpBundle\Infrastructure\Sdk\SiteToolLoader;
use Phil\McpBundle\Tests\Fixture\CountingLimiter;
use Phil\McpBundle\Tests\Fixture\CountingLock;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use Phil\McpBundle\Tests\Fixture\FixedCaller;
use Phil\McpBundle\Tests\Fixture\InMemoryApprovalStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SiteToolLoader::class)]
final class SiteToolLoaderTest extends TestCase
{
    private Registry $registry;

    private Session $session;

    private Approvals $approvals;

    #[Override]
    protected function setUp(): void
    {
        $this->registry = new Registry();
        $this->session = new Session(new InMemorySessionStore());
        $this->session->set('protocol_version', '2025-11-25');

        $this->approvals = new Approvals(new InMemoryApprovalStore(), new CountingLock(), new MockClock('2026-12-16 10:00:00'));
    }

    public function testNothingWhileTheServerIsOff(): void
    {
        $this->loader([new ExampleTool()], enabled: false)->load($this->registry);

        self::assertFalse($this->registry->hasTools());
    }

    public function testAToolThatReadsAsTheAgentSeesIt(): void
    {
        $this->loader([new ExampleTool(exposures: [Exposure::PrivateData])])->load($this->registry);

        $tool = $this->registry->getTool('events.list')->tool;
        $annotations = $this->annotations('events.list');
        self::assertSame('Events', $tool->title);
        self::assertSame('Lists the events of the site.', $tool->description);
        self::assertSame(['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]], $tool->inputSchema);
        self::assertSame('Events', $annotations->title);
        self::assertTrue($annotations->readOnlyHint);
        self::assertFalse($annotations->destructiveHint);
        self::assertFalse($annotations->openWorldHint);
    }

    public function testAToolThatWritesAsTheAgentSeesIt(): void
    {
        $this->loader([ExampleTool::writing()], writes: true)->load($this->registry);

        $annotations = $this->annotations('events.cancel');
        self::assertFalse($annotations->readOnlyHint);
        self::assertTrue($annotations->destructiveHint);
    }

    public function testOutsideTextAndAWayOutAreTheOpenWorld(): void
    {
        $this->loader([
            new ExampleTool('comments.read', ToolAccess::Read, [Exposure::OutsideText]),
            new ExampleTool('mail.send', ToolAccess::Read, [Exposure::Exfiltration]),
        ])->load($this->registry);

        self::assertTrue($this->annotations('comments.read')->openWorldHint);
        self::assertTrue($this->annotations('mail.send')->openWorldHint);
    }

    public function testAnAllowedCallRunsWithTheAgentsArgumentsOnly(): void
    {
        $tool = new ExampleTool(exposures: [Exposure::PrivateData]);
        $this->loader([$tool])->load($this->registry);

        $result = $this->call('events.list', ['id' => 7]);

        self::assertFalse($result->isError);
        self::assertSame([['id' => 7]], $tool->calls());
        self::assertSame(['ran' => 'events.list', 'arguments' => ['id' => 7]], $result->structuredContent);
        self::assertSame(['private_data'], $this->session->get(SiteToolLoader::EXPOSURES));
    }

    public function testARefusalIsAToolErrorTheAgentReads(): void
    {
        $tool = new ExampleTool();
        $this->loader([$tool], caller: FixedCaller::holding('events:read'))->load($this->registry);

        $result = $this->call('events.list', []);

        self::assertTrue($result->isError);
        self::assertSame('The API token does not grant the tool "events.list".', $this->text($result));
        self::assertSame([], $tool->calls());
        self::assertNull($this->session->get(SiteToolLoader::EXPOSURES));
    }

    public function testTheSessionRemembersWhatItWasExposedTo(): void
    {
        $post = new ExampleTool('web.post', ToolAccess::Read, [Exposure::Exfiltration]);
        $this->loader([
            new ExampleTool('members.read', ToolAccess::Read, [Exposure::PrivateData]),
            new ExampleTool('comments.read', ToolAccess::Read, [Exposure::OutsideText]),
            $post,
        ])->load($this->registry);

        self::assertFalse($this->call('members.read', [])->isError);
        self::assertFalse($this->call('comments.read', [])->isError);
        $result = $this->call('web.post', []);

        self::assertTrue($result->isError);
        self::assertStringContainsString('combine private data, outside text and a way to send data out', $this->text($result));
        self::assertSame([], $post->calls());
        self::assertSame(['private_data', 'outside_text'], $this->session->get(SiteToolLoader::EXPOSURES));
    }

    public function testAWriteIsRefusedUntilAPersonApprovesItThenRunsOnce(): void
    {
        $tool = ExampleTool::writing();
        $this->loader([$tool], writes: true)->load($this->registry);

        $refused = $this->call('events.cancel', ['id' => 7]);
        self::assertTrue($refused->isError);
        self::assertStringContainsString('waits for a person to approve the call', $this->text($refused));
        self::assertCount(0, $tool->calls());

        $pending = $this->approvals->pending();
        self::assertCount(1, $pending);
        self::assertSame(['id' => 7], $pending[0]->arguments);

        $this->approvals->approve($pending[0]->id);
        self::assertFalse($this->call('events.cancel', ['id' => 7])->isError);
        self::assertCount(1, $tool->calls());

        self::assertTrue($this->call('events.cancel', ['id' => 7])->isError);
        self::assertSame([['id' => 7]], $tool->calls());
    }

    public function testOffUnlessTurnedOn(): void
    {
        $guard = new ToolCallGuard(new CountingLimiter(), $this->approvals, true);
        new SiteToolLoader(new ToolCatalogue([new ExampleTool()]), $guard, FixedCaller::holding('mcp', 'events:read'))->load($this->registry);

        self::assertFalse($this->registry->hasTools());
    }

    public function testARefusalCarriesTheSitesReason(): void
    {
        $loader = $this->loader([new ExampleTool()], caller: new FixedCaller(null));

        try {
            $loader->call(new ExampleTool(), []);
            self::fail('The call was allowed.');
        } catch (ToolCallException $toolCallException) {
            self::assertSame(0, $toolCallException->getCode());
            self::assertInstanceOf(ToolCallRefused::class, $toolCallException->getPrevious());
            self::assertSame(Refusal::Unauthenticated, $toolCallException->getPrevious()->refusal);
        }
    }

    public function testACallWithoutASession(): void
    {
        $tool = new ExampleTool();
        $loader = $this->loader([$tool]);

        self::assertSame(['ran' => 'events.list', 'arguments' => ['id' => 7]], $loader->call($tool, ['id' => 7, '_session' => 'not a session', '_request' => null]));
    }

    public function testTheProtocolWithoutSessionsDoesNotForgetTheTrifecta(): void
    {
        $post = new ExampleTool('web.post', ToolAccess::Read, [Exposure::Exfiltration]);
        $loader = $this->loader([...$this->reading(), $post]);
        $server = Server::builder()->setServerInfo('site', '1.0')->addLoaders([$loader])->buildStateless();
        $results = [];

        foreach (['members.read', 'comments.read', 'web.post'] as $id => $name) {
            $message = $server->handleInline(json_encode(['jsonrpc' => '2.0', 'id' => $id + 1, 'method' => 'tools/call', 'params' => [
                'name' => $name,
                'arguments' => new stdClass(),
                '_meta' => [
                    'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
                    'io.modelcontextprotocol/clientInfo' => ['name' => 'agent', 'version' => '1'],
                    'io.modelcontextprotocol/clientCapabilities' => new stdClass(),
                ],
            ]], \JSON_THROW_ON_ERROR));
            $results[] = $message->toJson();
        }

        self::assertSame([], $post->calls());
        self::assertStringContainsString('"ran":"members.read"', $results[0]);
        self::assertStringContainsString('"ran":"comments.read"', $results[1]);
        self::assertStringContainsString('Without a session, the API token could combine', $results[2]);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function versionsWithoutMemory(): iterable
    {
        yield 'the revision without sessions' => ['2026-07-28'];
        yield 'an unknown revision' => ['2099-01-01'];
        yield 'no revision' => [null];
    }

    #[DataProvider('versionsWithoutMemory')]
    public function testASessionThatForgetsRefusesTheWayOutToATokenThatReachesTheThree(?string $version): void
    {
        $this->session->set('protocol_version', $version);
        $post = new ExampleTool('web.post', ToolAccess::Read, [Exposure::Exfiltration]);
        $this->loader([...$this->reading(), $post])->load($this->registry);

        self::assertFalse($this->call('members.read', [])->isError);
        self::assertFalse($this->call('comments.read', [])->isError);
        self::assertStringStartsWith('Without a session, the API token could combine', $this->text($this->call('web.post', [])));
        self::assertSame([], $post->calls());
        self::assertNull($this->session->get(SiteToolLoader::EXPOSURES));
    }

    public function testWithoutASessionTheWayOutStaysOpenToATokenThatCannotReachTheThree(): void
    {
        $post = new ExampleTool('web.post', ToolAccess::Read, [Exposure::Exfiltration]);
        $hidden = new ExampleTool('drafts.edit', ToolAccess::Write, [Exposure::PrivateData]);
        [$members, $comments] = $this->reading('members:read');

        $loader = $this->loader([$members, $comments, $hidden, $post]);
        $loader->call($post, []);
        self::assertCount(1, $post->calls(), 'a scope the token lacks and a tool that is not offered count for nothing');

        $this->expectExceptionObject(new ToolCallException(Refusal::LethalToken->explain('web.post')));
        $this->loader([$members, $comments, $post], caller: FixedCaller::holding('mcp', 'events:read', 'members:read'))->call($post, []);
    }

    public function testWithoutASessionTheTrifectaTheSiteAllowsRuns(): void
    {
        $post = new ExampleTool('web.post', ToolAccess::Read, [Exposure::Exfiltration]);
        $this->loader([...$this->reading(), $post], lethal: true)->call($post, []);

        self::assertCount(1, $post->calls());
    }

    public function testWithoutASessionNorACallerTheWayOutNeedsAToken(): void
    {
        $post = new ExampleTool('web.post', ToolAccess::Read, [Exposure::Exfiltration]);

        $this->expectExceptionObject(new ToolCallException(Refusal::Unauthenticated->explain('web.post')));
        $this->loader([...$this->reading(), $post], caller: new FixedCaller(null))->call($post, []);
    }

    /**
     * @return array{ExampleTool, ExampleTool}
     */
    private function reading(string $membersScope = 'events:read'): array
    {
        return [
            new ExampleTool('members.read', ToolAccess::Read, [Exposure::PrivateData], $membersScope),
            new ExampleTool('comments.read', ToolAccess::Read, [Exposure::OutsideText]),
        ];
    }

    /**
     * @param list<SiteTool> $tools
     */
    private function loader(array $tools, bool $enabled = true, bool $writes = false, ?FixedCaller $caller = null, bool $lethal = false): SiteToolLoader
    {
        $guard = new ToolCallGuard(new CountingLimiter(), $this->approvals, $enabled, 'mcp', $writes, $lethal);

        return new SiteToolLoader(new ToolCatalogue($tools, $writes), $guard, $caller ?? FixedCaller::holding('mcp', 'events:read', 'events:write'), $enabled);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function call(string $name, array $arguments): CallToolResult
    {
        $response = new CallToolHandler($this->registry, new ReferenceHandler())->handle(new CallToolRequest($name, $arguments)->withId(1), $this->session);

        self::assertInstanceOf(Response::class, $response);
        self::assertInstanceOf(CallToolResult::class, $response->result);

        return $response->result;
    }

    private function annotations(string $name): ToolAnnotations
    {
        $annotations = $this->registry->getTool($name)->tool->annotations;
        self::assertNotNull($annotations);

        return $annotations;
    }

    private function text(CallToolResult $result): string
    {
        $content = $result->content[0] ?? null;
        self::assertInstanceOf(TextContent::class, $content);
        self::assertIsString($content->text);

        return $content->text;
    }
}
