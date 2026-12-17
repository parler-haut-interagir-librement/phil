<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain;

use Phil\McpBundle\Domain\Exception\InvalidToolDefinition;

/**
 * A tool as a module declares it: what the agent sees of it, the scope an API token needs to call it, whether it
 * writes, and what it exposes the agent to.
 */
final readonly class ToolDefinition
{
    /** The tool names of MCP (2025-11-25): 1 to 128 ASCII letters, digits, "_", "-" and ".". */
    private const string NAME = '/^[A-Za-z0-9_.-]{1,128}$/D';

    /** @var list<Exposure> */
    public array $exposures;

    /**
     * @param array<string, mixed> $inputSchema the JSON Schema of the arguments, an object
     * @param iterable<Exposure>   $exposures
     *
     * @throws InvalidToolDefinition
     */
    public function __construct(
        public string $name,
        public string $description,
        public string $scope,
        public ToolAccess $access = ToolAccess::Read,
        iterable $exposures = [],
        public array $inputSchema = ['type' => 'object'],
        public ?string $title = null,
    ) {
        if (1 !== preg_match(self::NAME, $name)) {
            throw new InvalidToolDefinition(\sprintf('A tool name is 1 to 128 ASCII letters, digits, "_", "-" or ".": "%s" is not.', $name));
        }

        if ('' === trim($description)) {
            throw new InvalidToolDefinition(\sprintf('The tool "%s" has no description: the agent reads it to choose the tool.', $name));
        }

        if ('' === trim($scope)) {
            throw new InvalidToolDefinition(\sprintf('The tool "%s" names no scope an API token needs to call it.', $name));
        }

        if ('object' !== ($inputSchema['type'] ?? null)) {
            throw new InvalidToolDefinition(\sprintf('The input schema of the tool "%s" is not of type "object", as MCP requires.', $name));
        }

        $unique = [];

        foreach ($exposures as $exposure) {
            $unique[$exposure->value] = $exposure;
        }

        $this->exposures = array_values($unique);
    }

    public function writes(): bool
    {
        return ToolAccess::Write === $this->access;
    }

    public function exposes(Exposure $exposure): bool
    {
        return \in_array($exposure, $this->exposures, true);
    }
}
