<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Audit;

use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\McpBundle\Application\Contract\CallJournal;
use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Approval\ApprovalStatus;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Domain\ToolDefinition;

/**
 * The decisions on the tool calls in the trail of phil/audit-bundle: the tool, the caller, the reason and the approval,
 * never the arguments. A refusal nobody authenticated is left to the log, so that anonymous requests cannot fill the
 * trail. An actor that is not an identifier the trail indexes — an e-mail address, say — is left out rather than
 * written in the clear into a chain that cannot erase it; so is a tool whose name the trail does not index.
 */
final readonly class AuditCallJournal implements CallJournal
{
    public const string TOOL = 'mcp_tool';

    public const string APPROVAL = 'mcp_approval';

    private const string IDENTIFIER = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D';

    public function __construct(
        private AuditTrail $trail,
        private string $segment = 'mcp',
    ) {
    }

    #[Override]
    public function allowed(ToolDefinition $tool, Caller $caller): void
    {
        $this->trail->record($this->segment, ['tool' => $tool->name, 'access' => $tool->access->value], Facts::of('mcp.call.allowed', $this->actor($caller->id), $this->tool($tool)));
    }

    #[Override]
    public function refused(ToolDefinition $tool, ?Caller $caller, Refusal $refusal, ?string $approvalId): void
    {
        if (!$caller instanceof Caller) {
            return;
        }

        $this->trail->record($this->segment, ['tool' => $tool->name, 'reason' => $refusal->value, 'approval' => $approvalId], Facts::of('mcp.call.refused', $this->actor($caller->id), $this->tool($tool)));
    }

    #[Override]
    public function decided(Approval $approval, ?string $decidedBy): void
    {
        $action = ApprovalStatus::Approved === $approval->status() ? 'mcp.approval.approved' : 'mcp.approval.denied';

        $this->trail->record($this->segment, ['tool' => $approval->toolName, 'caller' => $this->actor($approval->callerId), 'page' => null !== $decidedBy], Facts::of($action, null === $decidedBy ? null : $this->actor($decidedBy), Subject::of(self::APPROVAL, $approval->id)));
    }

    private function tool(ToolDefinition $tool): ?Subject
    {
        return null === $this->actor($tool->name) ? null : Subject::of(self::TOOL, $tool->name);
    }

    private function actor(string $id): ?string
    {
        return 1 === preg_match(self::IDENTIFIER, $id) ? $id : null;
    }
}
