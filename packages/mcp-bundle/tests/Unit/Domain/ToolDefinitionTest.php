<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Domain;

use Phil\McpBundle\Domain\Exception\InvalidToolDefinition;
use Phil\McpBundle\Domain\Exposure;
use Phil\McpBundle\Domain\ToolAccess;
use Phil\McpBundle\Domain\ToolDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolDefinition::class)]
#[CoversClass(InvalidToolDefinition::class)]
final class ToolDefinitionTest extends TestCase
{
    public function testItsDefaults(): void
    {
        $tool = new ToolDefinition('events.list', 'Lists the events.', 'events:read');

        self::assertSame(ToolAccess::Read, $tool->access);
        self::assertSame([], $tool->exposures);
        self::assertSame(['type' => 'object'], $tool->inputSchema);
        self::assertNull($tool->title);
        self::assertFalse($tool->writes());
    }

    public function testAToolThatWritesWithItsExposuresOnceEach(): void
    {
        $tool = new ToolDefinition('mail.send', 'Sends a message.', 'mail:send', ToolAccess::Write, [Exposure::Exfiltration, Exposure::PrivateData, Exposure::Exfiltration], ['type' => 'object', 'required' => ['to']], 'Send');

        self::assertTrue($tool->writes());
        self::assertSame([Exposure::Exfiltration, Exposure::PrivateData], $tool->exposures);
        self::assertTrue($tool->exposes(Exposure::PrivateData));
        self::assertFalse($tool->exposes(Exposure::OutsideText));
        self::assertSame(['type' => 'object', 'required' => ['to']], $tool->inputSchema);
        self::assertSame('Send', $tool->title);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validNames(): iterable
    {
        yield 'one character' => ['a'];
        yield 'every allowed character' => ['Az09_.-'];
        yield '128 characters' => [str_repeat('a', 128)];
    }

    #[DataProvider('validNames')]
    public function testAValidName(string $name): void
    {
        self::assertSame($name, new ToolDefinition($name, 'Does it.', 'scope')->name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield '129 characters' => [str_repeat('a', 129)];
        yield 'a space' => ['events list'];
        yield 'a slash' => ['events/list'];
        yield 'a trailing line feed' => ["events\n"];
        yield 'a letter outside ASCII' => ['événements'];
    }

    #[DataProvider('invalidNames')]
    public function testAnInvalidName(string $name): void
    {
        $this->expectException(InvalidToolDefinition::class);
        $this->expectExceptionMessageIs(\sprintf('A tool name is 1 to 128 ASCII letters, digits, "_", "-" or ".": "%s" is not.', $name));

        new ToolDefinition($name, 'Does it.', 'scope');
    }

    public function testADescriptionIsRequired(): void
    {
        $this->expectException(InvalidToolDefinition::class);
        $this->expectExceptionMessageIs('The tool "events.list" has no description: the agent reads it to choose the tool.');

        new ToolDefinition('events.list', " \t", 'scope');
    }

    public function testAScopeIsRequired(): void
    {
        $this->expectException(InvalidToolDefinition::class);
        $this->expectExceptionMessageIs('The tool "events.list" names no scope an API token needs to call it.');

        new ToolDefinition('events.list', 'Lists.', ' ');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function schemasNotOfObjects(): iterable
    {
        yield 'no type' => [['properties' => []]];
        yield 'an array' => [['type' => 'array']];
    }

    /**
     * @param array<string, mixed> $schema
     */
    #[DataProvider('schemasNotOfObjects')]
    public function testTheInputSchemaDescribesAnObject(array $schema): void
    {
        $this->expectException(InvalidToolDefinition::class);
        $this->expectExceptionMessageIs('The input schema of the tool "events.list" is not of type "object", as MCP requires.');

        new ToolDefinition('events.list', 'Lists.', 'scope', inputSchema: $schema);
    }
}
