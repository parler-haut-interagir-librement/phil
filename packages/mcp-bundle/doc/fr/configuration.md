<!-- phil-dev source-sha256=332196faaf7627e4b201e0ee1a3743d62b96007c8f7360c0814c37db6acea959 -->
# Configuration

La configuration du bundle se trouve sous `phil_mcp` :

```yaml
# config/packages/phil_mcp.yaml
phil_mcp:
    enabled: true
    access_scope: mcp
    allow_writes: false
    allow_lethal_trifecta: false
    approval_ttl: 900
    rate_limit:
        limit: 60
        interval: '1 minute'
    # rate_limiter: limiter.mcp
    cache: cache.app
    clock: clock
    lock_factory: lock.factory
    require_access_token: true
    audit:
        enabled: true
        segment: mcp
    page:
        layout: '@PhilMcp/layout.html.twig'
    local_scopes: []
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `false` | Si les agents peuvent appeler les outils. Éteint, aucun outil n'est listé et chaque appel est refusé. |
| `access_scope` | `mcp` | La portée qu'un jeton d'API doit détenir pour appeler un outil, en plus de la portée de l'outil. |
| `allow_writes` | `false` | Si les outils qui modifient le site sont listés ; chaque appel de l'un d'eux attend encore l'approbation d'une personne. |
| `allow_lethal_trifecta` | `false` | Si une session, ou un jeton employé sans session, peut réunir données privées, texte extérieur et moyen de sortie. Laissez-la fermée. |
| `approval_ttl` | `900` | Combien de secondes une approbation attend sa décision, puis son appel ; 60 au moins. |
| `rate_limit.limit` | `60` | Les appels qu'un jeton peut faire dans l'intervalle, sur une fenêtre glissante ; 1 au moins. |
| `rate_limit.interval` | `1 minute` | La fenêtre, telle que PHP lit une durée. |
| `rate_limiter` | `null` | Une fabrique de limiteurs de symfony/rate-limiter, par son identifiant de service, utilisée au lieu de `rate_limit`. |
| `cache` | `cache.app` | Le pool PSR-6 des approbations et de la limite de débit intégrée. |
| `clock` | `clock` | L'horloge PSR-20 des approbations. |
| `lock_factory` | `lock.factory` | La `LockFactory` de symfony/lock qui laisse un seul processus à la fois utiliser ou décider les approbations. |
| `require_access_token` | `true` | Si les points d'accès de symfony/mcp-bundle refusent une requête qu'aucun jeton d'accès accordant `access_scope` n'a authentifiée. |
| `audit.enabled` | `true` | Si les décisions vont dans la piste de phil/audit-bundle, quand ce bundle est enregistré. |
| `audit.segment` | `mcp` | Le segment de la piste. |
| `page.layout` | `@PhilMcp/layout.html.twig` | Le gabarit Twig autour de la page des approbations ; il remplit les blocs `title` et `main`. |
| `local_scopes` | `[]` | Les portées d'un serveur lancé sur STDIO depuis la console, qu'aucun jeton n'authentifie. |

Les comptes de la limite de débit et les approbations vivent dans le pool de cache : un pool partagé par les serveurs
web du site, Redis ou une base de données, compte et approuve pour tous. Un pool qui évince une approbation ne fait que
pousser l'agent à la redemander. Le verrou des approbations demande un magasin partagé de la même façon ; celui de
FrameworkBundle par défaut, `flock`, ne tient que pour un serveur.
