<!-- phil-dev source-sha256=acca83183cce564a18f2e5d7a5fa4d4364293251efe266c8a5b3cbf4888ff74b -->
# Points d'extension

| Service ou étiquette | Ce qu'une application en fait |
|---|---|
| `phil_mcp.tool` | L'étiquette des outils ; un service qui implémente `SiteTool` la reçoit par autoconfiguration. |
| `Phil\McpBundle\Application\Contract\CallerResolver` | Remplacé pour nommer l'appelant autrement que par le jeton d'API. |
| `Phil\McpBundle\Application\Contract\CallLimiter` | Remplacé pour compter les appels autrement ; `rate_limiter` donne une fabrique de symfony/rate-limiter. |
| `Phil\McpBundle\Application\Contract\ApprovalStore` | Remplacé pour garder les approbations ailleurs que dans le pool de cache, dans une base de données par exemple. |
| `Phil\McpBundle\Application\Contract\ApprovalLock` | Remplacé pour verrouiller les approbations autrement ; `lock_factory` donne une fabrique de symfony/lock. |
| `Phil\McpBundle\Application\Contract\CallJournal` | Défini pour garder les décisions ailleurs que dans la piste de phil/audit-bundle, qui le prend quand il est installé. |
| `Phil\McpBundle\Application\Approvals` | Appelé par une page de l'application qui liste, approuve et refuse les appels en attente, si la page du bundle ne convient pas. |
| `@PhilMcp/approvals.html.twig` | Remplacé dans `templates/bundles/PhilMcpBundle/` pour changer la page des approbations. |
| `Phil\McpBundle\Infrastructure\Sdk\SiteToolLoader` | Étiqueté `mcp.loader` : symfony/mcp-bundle lui remet le registre de chaque serveur. |

Les interfaces de `Application\Contract` sont stables dès la première version ; le reste peut changer tant que le
paquet est en 0.x.
