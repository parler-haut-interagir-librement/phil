<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application;

use Phil\McpBundle\Application\Contract\CallJournal;
use Phil\McpBundle\Application\Contract\CallLimiter;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Domain\SessionExposures;
use Phil\McpBundle\Domain\ToolDefinition;
use Psr\Log\LoggerInterface;

/**
 * The site's rules, checked before every tool call, in this order: the server is on, an API token authenticated the
 * call and grants the server and the tool, the tool reads or the site allows writes, the caller is within its limit,
 * the session, or without one the token, does not complete the lethal trifecta, and a person approved the call if it writes.
 *
 * Every decision is logged with the tool and the caller, never with the arguments, which may hold private data, and
 * kept in the journal when there is one.
 */
final readonly class ToolCallGuard
{
    public function __construct(
        private CallLimiter $limiter,
        private Approvals $approvals,
        private bool $enabled = false,
        private string $accessScope = 'mcp',
        private bool $writesAllowed = false,
        private bool $lethalTrifectaAllowed = false,
        private ?LoggerInterface $logger = null,
        private ?CallJournal $journal = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $arguments
     *
     * @return SessionExposures what the session is exposed to once the call ran
     *
     * @throws ToolCallRefused
     */
    public function authorize(ToolDefinition $tool, array $arguments, ?Caller $caller, SessionExposures $session): SessionExposures
    {
        try {
            $after = $this->check($tool, $arguments, $caller, $session);
        } catch (ToolCallRefused $toolCallRefused) {
            $this->logger?->warning('MCP tool call refused: {reason}.', ['tool' => $tool->name, 'caller' => $caller?->id, 'reason' => $toolCallRefused->refusal->value, 'approval' => $toolCallRefused->approvalId]);
            $this->journal?->refused($tool, $caller, $toolCallRefused->refusal, $toolCallRefused->approvalId);

            throw $toolCallRefused;
        }

        $this->logger?->info('MCP tool call allowed.', ['tool' => $tool->name, 'caller' => $caller->id, 'access' => $tool->access->value]);
        $this->journal?->allowed($tool, $caller);

        return $after;
    }

    /**
     * @param array<array-key, mixed> $arguments
     *
     * @phpstan-assert Caller $caller
     */
    private function check(ToolDefinition $tool, array $arguments, ?Caller $caller, SessionExposures $session): SessionExposures
    {
        $refuse = static fn (Refusal $refusal): ToolCallRefused => new ToolCallRefused($refusal, $tool->name);

        if (!$this->enabled) {
            throw $refuse(Refusal::Disabled);
        }

        if (!$caller instanceof Caller) {
            throw $refuse(Refusal::Unauthenticated);
        }

        if (!$caller->holds($this->accessScope) || !$caller->holds($tool->scope)) {
            throw $refuse(Refusal::MissingScope);
        }

        if ($tool->writes() && !$this->writesAllowed) {
            throw $refuse(Refusal::WritesDisabled);
        }

        if (!$this->limiter->consume($caller)) {
            throw $refuse(Refusal::RateLimited);
        }

        $after = $session->with($tool->exposures);

        if ($after->isLethal() && !$this->lethalTrifectaAllowed) {
            throw $refuse($session->remembered ? Refusal::LethalTrifecta : Refusal::LethalToken);
        }

        if ($tool->writes()) {
            $this->approvals->settle($tool, $arguments, $caller);
        }

        return $after;
    }
}
