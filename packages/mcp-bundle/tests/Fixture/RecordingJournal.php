<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Override;
use Phil\McpBundle\Application\Contract\CallJournal;
use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Domain\ToolDefinition;

final class RecordingJournal implements CallJournal
{
    /** @var list<string> */
    public array $entries = [];

    #[Override]
    public function allowed(ToolDefinition $tool, Caller $caller): void
    {
        $this->entries[] = \sprintf('allowed %s %s', $tool->name, $caller->id);
    }

    #[Override]
    public function refused(ToolDefinition $tool, ?Caller $caller, Refusal $refusal, ?string $approvalId): void
    {
        $this->entries[] = \sprintf('refused %s %s %s %s', $tool->name, $caller->id ?? '-', $refusal->value, $approvalId ?? '-');
    }

    #[Override]
    public function decided(Approval $approval, ?string $decidedBy): void
    {
        $this->entries[] = \sprintf('decided %s %s %s', $approval->id, $approval->status()->value, $decidedBy ?? '-');
    }
}
