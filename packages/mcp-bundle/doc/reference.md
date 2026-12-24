# Reference

| Type | Role |
|---|---|
| `PhilMcpBundle` | The bundle and its configuration `phil_mcp`. |
| `Domain\ToolDefinition` | A tool as a module declares it: name, description, scope, access, exposures, input schema. |
| `Domain\ToolAccess` | `Read` or `Write`. |
| `Domain\Exposure` | `PrivateData`, `OutsideText`, `Exfiltration`: the three of the lethal trifecta. |
| `Domain\SessionExposures` | What the calls of one session exposed the agent to, or what its token could reach without a session. |
| `Domain\Caller` | The caller: its id, its scopes, and the account its token acts for. |
| `Domain\Refusal` | Why a call is refused, and what the agent reads. |
| `Domain\Approval\Approval`, `ApprovalStatus` | A person's decision on one call that writes, and its owner. |
| `Domain\Approval\ArgumentsFingerprint` | The arguments of a call, in any key order, as an approval is tied to them. |
| `Domain\Exception\McpException` | Every exception of the bundle: `InvalidToolDefinition`, `ToolCallRefused`, `UnknownApproval`. |
| `Application\Contract\SiteTool` | What a module implements to offer a tool. |
| `Application\Contract\CallerResolver`, `CallLimiter`, `ApprovalStore`, `ApprovalLock` | The ports of the caller, the rate limit, the approvals and their lock. |
| `Application\Contract\CallJournal` | Where the decisions are kept beside the log. |
| `Application\ToolCatalogue` | The tools by name, those that write left out unless allowed. |
| `Application\ToolCallGuard` | The rules checked before every call, and their logs. |
| `Application\Approvals` | Asking, listing, approving, denying and using the approvals, under the lock; by the operator or the owner. |
| `Infrastructure\Sdk\SiteToolLoader` | The tools in the registry of every server of symfony/mcp-bundle, each call guarded. |
| `Infrastructure\Security\TokenCallerResolver` | The caller from the API token or the OAuth access token, or the console's operator. |
| `Infrastructure\Http\RequireAccessToken` | The endpoints of symfony/mcp-bundle refused without an access token granting `access_scope`. |
| `Infrastructure\Http\ApprovalsController` | The page of the approvals, `phil_mcp_approvals` and `phil_mcp_approval_decide`. |
| `Infrastructure\Lock\LockFactoryApprovalLock` | The lock of the approvals on symfony/lock. |
| `Infrastructure\Audit\AuditCallJournal` | The decisions in the trail of phil/audit-bundle. |
| `Infrastructure\RateLimit\RateLimiterCallLimiter` | The rate limit on symfony/rate-limiter. |
| `Infrastructure\Cache\CacheApprovalStore` | The approvals in a PSR-6 cache pool. |
| `Infrastructure\Console\ListApprovalsCommand` | `phil:mcp:approvals`. |
| `Infrastructure\Console\DecideApprovalCommand` | `phil:mcp:approve`, with `--deny`. |
| `Infrastructure\DependencyInjection\McpServices` | The services, from the configuration. |

Every type is under `Phil\McpBundle\`.
