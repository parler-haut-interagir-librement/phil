<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain\Exception;

use Phil\McpBundle\Domain\Refusal;
use RuntimeException;

/**
 * A call the site's rules refuse, with a message written for the agent: it says why, never what the site holds.
 */
final class ToolCallRefused extends RuntimeException implements McpException
{
    public function __construct(
        public readonly Refusal $refusal,
        public readonly string $toolName,
        public readonly ?string $approvalId = null,
    ) {
        parent::__construct($refusal->explain($toolName, $approvalId));
    }
}
