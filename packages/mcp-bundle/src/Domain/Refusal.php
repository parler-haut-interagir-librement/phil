<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain;

/**
 * Why the site's rules refuse a tool call.
 */
enum Refusal: string
{
    case Disabled = 'disabled';
    case Unauthenticated = 'unauthenticated';
    case MissingScope = 'missing_scope';
    case WritesDisabled = 'writes_disabled';
    case RateLimited = 'rate_limited';
    case LethalTrifecta = 'lethal_trifecta';
    case LethalToken = 'lethal_token';
    case ApprovalRequired = 'approval_required';
    case ApprovalDenied = 'approval_denied';

    public function explain(string $toolName, ?string $approvalId = null): string
    {
        return match ($this) {
            self::Disabled => "This site's MCP server is turned off.",
            self::Unauthenticated => 'Calling a tool needs an API token of this site.',
            self::MissingScope => \sprintf('The API token does not grant the tool "%s".', $toolName),
            self::WritesDisabled => \sprintf('The tool "%s" changes the site, and this site only allows tools that read.', $toolName),
            self::RateLimited => 'Too many tool calls: wait before calling again.',
            self::LethalTrifecta => \sprintf('The tool "%s" would let this session combine private data, outside text and a way to send data out; start a new session for it.', $toolName),
            self::LethalToken => \sprintf('Without a session, the API token could combine private data, outside text and the way the tool "%s" sends data out; use a token with narrower scopes, or a client that keeps a session.', $toolName),
            self::ApprovalRequired => \sprintf('The tool "%s" changes the site and waits for a person to approve the call %s; call it again with the same arguments once approved.', $toolName, $approvalId ?? ''),
            self::ApprovalDenied => \sprintf('A person refused the call %s of the tool "%s"; do not try it again.', $approvalId ?? '', $toolName),
        };
    }
}
