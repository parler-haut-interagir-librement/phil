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
use PHPUnit\Framework\TestCase;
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

    /**
     * @param list<SiteTool> $tools
     */
    private function loader(array $tools, bool $enabled = true, bool $writes = false, ?FixedCaller $caller = null): SiteToolLoader
    {
        $guard = new ToolCallGuard(new CountingLimiter(), $this->approvals, $enabled, 'mcp', $writes);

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
