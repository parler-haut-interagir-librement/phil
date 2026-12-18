<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Application;

use Phil\McpBundle\Application\ToolCatalogue;
use Phil\McpBundle\Domain\Exception\InvalidToolDefinition;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolCatalogue::class)]
final class ToolCatalogueTest extends TestCase
{
    public function testOnlyTheToolsThatReadByDefault(): void
    {
        $read = new ExampleTool('events.list');
        $catalogue = new ToolCatalogue([$read, ExampleTool::writing('events.cancel')]);

        self::assertSame(['events.list' => $read], $catalogue->exposed());
    }

    public function testEveryToolOnceWritesAreAllowed(): void
    {
        $read = new ExampleTool('events.list');
        $write = ExampleTool::writing('events.cancel');

        self::assertSame(['events.list' => $read, 'events.cancel' => $write], new ToolCatalogue([$read, $write], true)->exposed());
    }

    public function testTwoToolsOfOneName(): void
    {
        $this->expectException(InvalidToolDefinition::class);
        $this->expectExceptionMessageIs('Two tools are named "events.list": MCP calls a tool by its name alone.');

        new ToolCatalogue([new ExampleTool('events.list'), new ExampleTool('events.list')]);
    }

    public function testTwoToolsOfOneNameEvenWhenOneIsLeftOut(): void
    {
        $this->expectException(InvalidToolDefinition::class);

        new ToolCatalogue([ExampleTool::writing('events.list'), new ExampleTool('events.list')]);
    }
}
