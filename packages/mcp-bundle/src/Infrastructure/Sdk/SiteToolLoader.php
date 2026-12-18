<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Sdk;

use Closure;
use Mcp\Capability\Registry\Loader\LoaderInterface;
use Mcp\Capability\Registry\ReferenceHandler;
use Mcp\Capability\RegistryInterface;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Session\SessionInterface;
use Override;
use Phil\McpBundle\Application\Contract\CallerResolver;
use Phil\McpBundle\Application\Contract\SiteTool;
use Phil\McpBundle\Application\ToolCallGuard;
use Phil\McpBundle\Application\ToolCatalogue;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Domain\Exposure;
use Phil\McpBundle\Domain\SessionExposures;
use Phil\McpBundle\Domain\ToolAccess;

/**
 * Puts the site's tools in the registry of every MCP server of symfony/mcp-bundle, each call going through the
 * site's rules first. A refusal reaches the agent as a tool error it can read, not as a protocol error.
 */
final readonly class SiteToolLoader implements LoaderInterface
{
    /** Where the session keeps what its calls exposed the agent to. */
    public const string EXPOSURES = 'phil_mcp.exposures';

    public function __construct(
        private ToolCatalogue $catalogue,
        private ToolCallGuard $guard,
        private CallerResolver $callers,
        private bool $enabled = false,
    ) {
    }

    #[Override]
    public function load(RegistryInterface $registry): void
    {
        if (!$this->enabled) {
            return;
        }

        $loader = $this;

        foreach ($this->catalogue->exposed() as $tool) {
            // A closure scoped to ReferenceHandler receives the raw arguments, with "_session" and "_request": the SDK's
            // own ExplicitElementLoader registers its handlers so.
            $handler = Closure::bind(static fn (array $arguments): mixed => $loader->call($tool, $arguments), null, ReferenceHandler::class);
            $registry->registerTool($this->describe($tool), $handler);
        }
    }

    /**
     * @param array<array-key, mixed> $arguments
     *
     * @throws ToolCallException when the site's rules refuse the call
     */
    public function call(SiteTool $tool, array $arguments): mixed
    {
        $session = $arguments['_session'] ?? null;
        unset($arguments['_session'], $arguments['_request']);
        $session = $session instanceof SessionInterface ? $session : null;

        try {
            $exposures = $this->guard->authorize($tool->definition(), $arguments, $this->callers->current(), SessionExposures::fromStored($session?->get(self::EXPOSURES)));
        } catch (ToolCallRefused $toolCallRefused) {
            throw new ToolCallException($toolCallRefused->getMessage(), previous: $toolCallRefused);
        }

        $session?->set(self::EXPOSURES, $exposures->toStored());

        /** @var array<string, mixed> $arguments */
        return $tool->call($arguments);
    }

    private function describe(SiteTool $tool): Tool
    {
        $definition = $tool->definition();
        $reads = ToolAccess::Read === $definition->access;

        return new Tool(
            $definition->name,
            $definition->title,
            $definition->inputSchema,
            $definition->description,
            new ToolAnnotations(
                title: $definition->title,
                readOnlyHint: $reads,
                destructiveHint: !$reads,
                openWorldHint: $definition->exposes(Exposure::OutsideText) || $definition->exposes(Exposure::Exfiltration),
            ),
        );
    }
}
