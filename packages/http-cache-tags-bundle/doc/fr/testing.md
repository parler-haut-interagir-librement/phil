<!-- phil-dev source-sha256=3108aef296e4d95a1402dd50e6ccc1170b2ace4aebaa96c30ea9f955f0a61359 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `CacheTag`, `ResponseTags`, `Invalidator` | Chaque vérification ; une seule fois chacune ; une seule purge ; aucun purgeur |
| `ResponseTagsListener`, `#[CacheTag]`, `cache_tag()`, `InvalidationFlushListener` | Les paramètres de route, ceux qui manquent, l'en-tête, les sous-requêtes, la fin d'une requête |
| `VarnishPurger`, `CloudflarePurger`, `InvalidateOnFlushListener` | Les requêtes envoyées, les lots de cent, les bornes des statuts ; les entités d'un flush |
| La durée et le `Vary` d'une page | La plus courte des fragments, un fragment privé, le prochain changement, un moment passé, une réponse sans date ou fraîche par son seul `Expires`, une durée qui n'est pas un nombre ; le `Vary` des fragments, une fois chacun |
| `ContextFingerprint`, `ContextCookieListener` | Les valeurs par défaut sans témoin, la clé, l'ordre, une valeur non déclarée, la borne ; le témoin posé, gardé, effacé, la réponse rendue privée |
| `PurgeScheduledCommand` | La fenêtre et ses bornes, les entités de chaque planification, l'absence d'horloge |
| `PhilHttpCacheTagsBundle` | Les services, les en-têtes, les purgeurs, le témoin de contexte, les réglages refusés |

Une suite fonctionnelle démarre un noyau avec FrameworkBundle, DoctrineBundle sur SQLite, TwigBundle et le bundle qui
purge un Varnish qui note ce qu'on lui demande, avec des sessions et un écouteur qui étiquette tard :
`HttpCacheTagsBundleTest` produit le rendu d'une page étiquetée, étiquette tardive comprise, et la purge quand un flush
la renomme, une fois la requête terminée. Derrière le `HttpCache` de Symfony, un catalogue en français ou en anglais,
avec un fragment qui lit `Sec-GPC`, est gardé une fois par langue et par réponse, requête sans langue comprise, pour la
durée de son fragment. Un visiteur dans une autre devise reçoit l'empreinte et une page privée ; une page publiée par
planification dans la fenêtre est purgée.

```sh
vendor/bin/phpunit packages/http-cache-tags-bundle/tests
```

## Bancs d'essai

Les bancs d'essai phpbench de `tests/Benchmark` mesurent les chemins critiques à plusieurs tailles. À la racine du
monodépôt :

```sh
composer bench -- packages/http-cache-tags-bundle/tests/Benchmark
```
