<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application;

use Phil\McpBundle\Application\Contract\SiteTool;
use Phil\McpBundle\Domain\Exception\InvalidToolDefinition;

/**
 * The tools the modules of the site declare, by name. Those that write are left out while the site allows reading
 * only, so an agent does not even see them.
 */
final readonly class ToolCatalogue
{
    /** @var array<string, SiteTool> */
    private array $tools;

    /**
     * @param iterable<SiteTool> $tools
     *
     * @throws InvalidToolDefinition when two tools share a name
     */
    public function __construct(iterable $tools, bool $writesAllowed = false)
    {
        $byName = [];
        $declared = [];

        foreach ($tools as $tool) {
            $definition = $tool->definition();

            if (isset($declared[$definition->name])) {
                throw new InvalidToolDefinition(\sprintf('Two tools are named "%s": MCP calls a tool by its name alone.', $definition->name));
            }

            $declared[$definition->name] = $definition->name;

            if ($writesAllowed || !$definition->writes()) {
                $byName[$definition->name] = $tool;
            }
        }

        $this->tools = $byName;
    }

    /**
     * @return array<string, SiteTool>
     */
    public function exposed(): array
    {
        return $this->tools;
    }
}
