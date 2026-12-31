<!-- phil-dev source-sha256=5972c0d4409fb32f3b6ddce54ac8920ba755777a7e686969861b4eda1f5b3d89 -->
# Référence

| Type | Genre | Rôle |
|---|---|---|
| `PhilHttpCacheTagsBundle` | `final class`, `AbstractBundle` | Alias `phil_http_cache_tags` ; `RESOLVER_TAG`, `CONTEXT_TAG`, `SCHEDULE_TAG` |
| `Domain\ValueObject\CacheTag` | `final readonly class` | Une étiquette |
| `Domain\Exception\InvalidCacheTag` | exception | Une étiquette impossible |
| `Domain\Exception\InvalidVaryHeader` | exception | Un nom d'en-tête selon lequel une réponse ne peut pas varier |
| `Domain\Exception\UndeclaredContextValue` | exception | Une valeur que son contexte n'a pas déclarée |
| `Application\ResponseTags` | service | Les étiquettes, les durées les plus courtes dans un navigateur et dans un cache partagé, les prochains changements et le `Vary` de la réponse en cours de rendu |
| `Application\ContextFingerprint` | service | L'empreinte des contextes du visiteur |
| `Application\CacheContext`, `ScheduledChanges` | interfaces | Un contexte d'une page en cache ; les changements planifiés |
| `Application\Contract\PurgeCursor` | interface | Où s'est arrêtée la purge des changements planifiés |
| `Application\Invalidator` | service | Les étiquettes à purger, purgées une seule fois |
| `Application\CacheTagPurger`, `CacheTagResolver` | interfaces | Un cache à purger ; les étiquettes d'une entité |
| `Infrastructure\Http\CacheTag` | attribut | Les étiquettes d'un contrôleur |
| `Infrastructure\Http\ResponseTagsListener` | écouteur | Les étiquettes de l'attribut ; l'en-tête, la durée et le `Vary` de la réponse principale |
| `Infrastructure\Http\ContextCookieListener` | écouteur | Le témoin de l'empreinte de contexte |
| `Infrastructure\Console\PurgeScheduledCommand` | commande | `phil:http-cache-tags:purge-scheduled` |
| `Infrastructure\Cache\CachePurgeCursor` | service | Le `PurgeCursor` dans `cache.app` |
| `Infrastructure\Http\InvalidationFlushListener` | écouteur | La purge à la fin d'une requête ou d'une commande |
| `Infrastructure\Doctrine\InvalidateOnFlushListener` | écouteur Doctrine | Les entités d'un flush invalidées |
| `Infrastructure\Purger\VarnishPurger`, `CloudflarePurger`, `PurgeFailed` | purgeurs | Varnish xkey ; l'API de Cloudflare |
| `Infrastructure\Twig\CacheTagExtension` | extension Twig | `cache_tag()`, `cache_max_age()`, `cache_changes_at()`, `cache_vary()` |
