# Extension points

| Service or tag | What an application does with it |
|---|---|
| `phil_mcp.tool` | The tag of the tools; a service implementing `SiteTool` gets it by autoconfiguration. |
| `Phil\McpBundle\Application\Contract\CallerResolver` | Replaced to name the caller otherwise than by the API token. |
| `Phil\McpBundle\Application\Contract\CallLimiter` | Replaced to count the calls otherwise; `rate_limiter` gives a factory of symfony/rate-limiter. |
| `Phil\McpBundle\Application\Contract\ApprovalStore` | Replaced to keep the approvals elsewhere than in the cache pool, in a database for one. |
| `Phil\McpBundle\Application\Contract\ApprovalLock` | Replaced to lock the approvals otherwise; `lock_factory` gives a factory of symfony/lock. |
| `Phil\McpBundle\Application\Contract\CallJournal` | Defined to keep the decisions elsewhere than in the trail of phil/audit-bundle, which takes it when installed. |
| `Phil\McpBundle\Application\Approvals` | Called by a page of the application that lists, approves and denies the waiting calls, if the bundle's page does not fit. |
| `@PhilMcp/approvals.html.twig` | Overridden in `templates/bundles/PhilMcpBundle/` to change the page of the approvals. |
| `Phil\McpBundle\Infrastructure\Sdk\SiteToolLoader` | Tagged `mcp.loader`: symfony/mcp-bundle hands it the registry of every server. |

The interfaces of `Application\Contract` are stable from the first release; the rest may change while the package is
at 0.x.
