<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A tool a module declares that MCP or the bundle cannot expose: its name, description, scope or input schema.
 */
final class InvalidToolDefinition extends InvalidArgumentException implements McpException
{
}
