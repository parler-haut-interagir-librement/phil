<!-- phil-dev source-sha256=fe7234d2635b6ebdb69b050f4aaa7520a6ca7bd065ae26a9322214e677f0fe5f -->
# Points d'extension

Ce qu'une application implémente, étiquette, configure ou utilise.

## Ports

### `CacheTagResolver`

`Phil\HttpCacheTagsBundle\Application\CacheTagResolver` : les étiquettes des réponses qui affichent une entité. Un
service qui l'implémente reçoit l'étiquette de service `phil_http_cache_tags.resolver` par configuration automatique.
Voir [Purge](purging.md).

| Méthode | Contrat |
|---|---|
| `tagsFor(object $entity): iterable<string>` | Les étiquettes à purger quand l'entité change, aucune pour une entité qu'il ne connaît pas ; peu coûteux, puisque chaque entité qu'un flush modifie est passée à chaque résolveur |

### `CacheContext`

`Phil\HttpCacheTagsBundle\Application\CacheContext` : ce qui, en dehors de l'URL, change une page pour chaque
visiteur qui la partage. Un service qui l'implémente reçoit l'étiquette de service `phil_http_cache_tags.context` par
configuration automatique. Voir [Durée et variantes](variants.md#lempreinte-de-contexte).

| Méthode | Contrat |
|---|---|
| `name(): string` | Un nom qui lui est propre parmi les contextes |
| `values(): non-empty-list<string>` | Chaque valeur que le contexte peut prendre, celle par défaut en premier ; leur nombre borne les variantes |
| `current(): string` | La valeur pour la requête en cours, l'une de `values()` |

### `ScheduledChanges`

`Phil\HttpCacheTagsBundle\Application\ScheduledChanges` : les entités dont la publication ou le retrait était
planifié. Un service qui l'implémente reçoit l'étiquette de service `phil_http_cache_tags.schedule` par configuration
automatique. Voir [Purge](purging.md#quand-une-publication-ou-un-retrait-était-planifié).

| Méthode | Contrat |
|---|---|
| `changedBetween(DateTimeImmutable $since, DateTimeImmutable $until): iterable<object>` | Les entités publiées ou retirées après `$since`, jusqu'à `$until` compris |

### `PurgeCursor`

`Phil\HttpCacheTagsBundle\Application\Contract\PurgeCursor` : où s'est arrêtée la purge des changements planifiés.
`CachePurgeCursor`, sur `cache.app`, par défaut ; un service propre à l'application, déclaré comme alias du port, le
garde là où vider le cache ne l'oublie pas.

| Méthode | Contrat |
|---|---|
| `last(): ?DateTimeImmutable` | La fin de la dernière fenêtre dont le cache a accepté la purge ; `null` quand elle n'est pas connue |
| `advance(DateTimeImmutable $until): void` | Garde ce moment |

### `CacheTagPurger`

`Phil\HttpCacheTagsBundle\Application\CacheTagPurger` : le cache placé devant. `VarnishPurger` ou `CloudflarePurger`,
selon `purger` ; un service propre à l'application, déclaré comme alias du port, remplace celui qui est configuré : un
purgeur Fastly, un CDN qui lui est propre.

| Méthode | Contrat |
|---|---|
| `purge(list<string> $tags): void` | Purge chaque réponse qui porte l'une des étiquettes ; essaie chaque cible même quand l'une échoue, puis lance une seule `PurgeFailed` qui nomme chaque échec |

## Étiquetage

| Depuis | Comment |
|---|---|
| Un contrôleur | `#[CacheTag('page:{id}', 'menu')]`, `{name}` étant un attribut de la requête |
| Un gabarit | `cache_tag()` |
| Le code | `ResponseTags::add()` |

Voir [Étiquetage](tagging.md).

## Durée et variantes

| Depuis | Comment |
|---|---|
| Un gabarit | `cache_max_age()`, `cache_changes_at()`, `cache_vary()` |
| Le code | `ResponseTags::maxAge()`, `lifetimes()`, `neverStore()`, `changesAt()`, `varyBy()` |
| Un fragment rendu en ligne | Son `Cache-Control` et son `Vary` |

Voir [Durée et variantes](variants.md).

## Configuration

| Option | Ce qu'elle étend |
|---|---|
| `header` | L'en-tête dans lequel les étiquettes sont écrites : `xkey`, `cache-tag` ou `surrogate-key` |
| `purger` | Le cache qui est purgé : aucun, `varnish` ou `cloudflare` |
| `varnish`, `cloudflare` | Où et comment |
| `http.client`, `http.timeout`, `http.max_duration` | Le client HTTP des purgeurs, `http_client` par défaut, et la durée qu'un appel de purge peut prendre : 5 secondes d'attente d'un octet, 10 pour l'appel entier, par défaut |
| `invalidate_entities` | Si chaque entité qu'un flush de Doctrine modifie est passée aux résolveurs |
| `context.cookie`, `context.max_variants` | Le témoin de l'empreinte de contexte, `phil_cache_context` par défaut, et le nombre de variantes d'une page que les contextes peuvent faire, 32 par défaut |

## Services

| Service | Comment une application l'utilise |
|---|---|
| `Invalidator` | `invalidate()` et `invalidateEntity()`, pour les étiquettes et les objets qu'aucun flush ne porte ; purgés une seule fois à la fin de la requête, de la commande ou du message |
| `ResponseTags` | Les étiquettes de la réponse courante ; public, remis à zéro entre les requêtes |
| `ContextFingerprint` | `current()`, l'empreinte des contextes du visiteur, `null` à leurs valeurs par défaut |
| `phil:http-cache-tags:purge-scheduled` | La commande qui purge les changements planifiés, chaque minute |

Les échecs de purge sont journalisés sur le canal `http_cache` : un gestionnaire Monolog de l'application sur ce canal
les envoie où elle veut.
