<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application\Contract;

use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Domain\ToolDefinition;

/**
 * Where the decisions on the tool calls are kept for later, beside the log: identifiers only, never the arguments,
 * which may hold private data.
 */
interface CallJournal
{
    public function allowed(ToolDefinition $tool, Caller $caller): void;

    /**
     * @param Caller|null $caller null when nobody authenticated the call
     */
    public function refused(ToolDefinition $tool, ?Caller $caller, Refusal $refusal, ?string $approvalId): void;

    /**
     * @param string|null $decidedBy the account that decided on the page, null for the operator in the console
     */
    public function decided(Approval $approval, ?string $decidedBy): void;
}
