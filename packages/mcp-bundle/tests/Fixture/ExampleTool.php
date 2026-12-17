<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Override;
use Phil\McpBundle\Application\Contract\SiteTool;
use Phil\McpBundle\Domain\Exposure;
use Phil\McpBundle\Domain\ToolAccess;
use Phil\McpBundle\Domain\ToolDefinition;

/**
 * A tool that answers what it was given, and keeps every call it ran.
 */
final class ExampleTool implements SiteTool
{
    /** @var list<array<string, mixed>> */
    private array $calls = [];

    /**
     * @param list<Exposure> $exposures
     */
    public function __construct(
        private readonly string $name = 'events.list',
        private readonly ToolAccess $access = ToolAccess::Read,
        private readonly array $exposures = [],
        private readonly string $scope = 'events:read',
    ) {
    }

    public static function writing(string $name = 'events.cancel'): self
    {
        return new self($name, ToolAccess::Write, [], 'events:write');
    }

    #[Override]
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            $this->name,
            'Lists the events of the site.',
            $this->scope,
            $this->access,
            $this->exposures,
            ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
            'Events',
        );
    }

    /**
     * @return list<array<string, mixed>> the arguments of every call it ran
     */
    public function calls(): array
    {
        return $this->calls;
    }

    #[Override]
    public function call(array $arguments): mixed
    {
        $this->calls[] = $arguments;

        return ['ran' => $this->name, 'arguments' => $arguments];
    }
}
