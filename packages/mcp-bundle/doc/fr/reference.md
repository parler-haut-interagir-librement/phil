<!-- phil-dev source-sha256=311101e5e347037c9aab1e13e66d2c96d8c75bb2d65508d5bb53ed80ca92e313 -->
# Référence

| Type | Rôle |
|---|---|
| `PhilMcpBundle` | Le bundle et sa configuration `phil_mcp`. |
| `Domain\ToolDefinition` | Un outil tel qu'un module le déclare : nom, description, portée, accès, expositions, schéma d'entrée. |
| `Domain\ToolAccess` | `Read` ou `Write`. |
| `Domain\Exposure` | `PrivateData`, `OutsideText`, `Exfiltration` : les trois de la triade létale. |
| `Domain\SessionExposures` | Ce à quoi les appels d'une session ont exposé l'agent, ou ce que son jeton peut atteindre sans session. |
| `Domain\Caller` | L'appelant : son identifiant, ses portées, et le compte pour lequel son jeton agit. |
| `Domain\Refusal` | Pourquoi un appel est refusé, et ce que l'agent lit. |
| `Domain\Approval\Approval`, `ApprovalStatus` | La décision d'une personne sur un appel qui écrit, et son propriétaire. |
| `Domain\Approval\ArgumentsFingerprint` | Les arguments d'un appel, dans n'importe quel ordre de clés, tels qu'une approbation y est liée. |
| `Domain\Exception\McpException` | Chaque exception du bundle : `InvalidToolDefinition`, `ToolCallRefused`, `UnknownApproval`. |
| `Application\Contract\SiteTool` | Ce qu'un module implémente pour offrir un outil. |
| `Application\Contract\CallerResolver`, `CallLimiter`, `ApprovalStore`, `ApprovalLock` | Les ports de l'appelant, de la limite de débit, des approbations et de leur verrou. |
| `Application\Contract\CallJournal` | Où les décisions sont gardées à côté du journal. |
| `Application\ToolCatalogue` | Les outils par nom, ceux qui écrivent laissés de côté sauf permission. |
| `Application\ToolCallGuard` | Les règles vérifiées avant chaque appel, et leurs journaux. |
| `Application\Approvals` | Demander, lister, approuver, refuser et utiliser les approbations, sous le verrou ; par l'opérateur ou le propriétaire. |
| `Infrastructure\Sdk\SiteToolLoader` | Les outils dans le registre de chaque serveur de symfony/mcp-bundle, chaque appel gardé. |
| `Infrastructure\Security\TokenCallerResolver` | L'appelant tiré du jeton d'API ou du jeton d'accès OAuth, ou l'opérateur de la console. |
| `Infrastructure\Http\RequireAccessToken` | Les points d'accès de symfony/mcp-bundle refusés sans jeton d'accès qui accorde `access_scope`. |
| `Infrastructure\Http\ApprovalsController` | La page des approbations, `phil_mcp_approvals` et `phil_mcp_approval_decide`. |
| `Infrastructure\Lock\LockFactoryApprovalLock` | Le verrou des approbations sur symfony/lock. |
| `Infrastructure\Audit\AuditCallJournal` | Les décisions dans la piste de phil/audit-bundle. |
| `Infrastructure\RateLimit\RateLimiterCallLimiter` | La limite de débit sur symfony/rate-limiter. |
| `Infrastructure\Cache\CacheApprovalStore` | Les approbations dans un pool de cache PSR-6. |
| `Infrastructure\Console\ListApprovalsCommand` | `phil:mcp:approvals`. |
| `Infrastructure\Console\DecideApprovalCommand` | `phil:mcp:approve`, avec `--deny`. |
| `Infrastructure\DependencyInjection\McpServices` | Les services, à partir de la configuration. |

Chaque type est sous `Phil\McpBundle\`.
