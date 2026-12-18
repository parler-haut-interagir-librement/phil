<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain;

/**
 * Whether a tool only reads what the site holds, or changes it: a write waits for a human's approval.
 */
enum ToolAccess: string
{
    case Read = 'read';
    case Write = 'write';
}
