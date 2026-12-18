<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application\Contract;

use Phil\McpBundle\Domain\ToolDefinition;

/**
 * A tool a module of the site offers agents. A service implementing it is collected by autoconfiguration; it runs
 * only once the site's rules allowed the call.
 */
interface SiteTool
{
    public function definition(): ToolDefinition;

    /**
     * @param array<string, mixed> $arguments the arguments, already checked against the input schema
     *
     * @return mixed what the agent receives: a string, or a value MCP writes as JSON
     */
    public function call(array $arguments): mixed;
}
