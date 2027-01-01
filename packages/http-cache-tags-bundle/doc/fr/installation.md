<!-- phil-dev source-sha256=f263e213017bfe1415ef6a7fef07b169647d79d15dd0b4e7c9ea31365941a887 -->
# Installation

| Prérequis | Version | Raison |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que déclare le bundle |
| `symfony/dependency-injection`, `symfony/config`, `symfony/http-kernel` | ^8.2 | La classe du bundle, sa configuration, les écouteurs |
| `doctrine/orm` | facultatif | Les étiquettes invalidées à chaque flush |
| `symfony/http-client` | facultatif | La purge de Varnish ou de Cloudflare |
| `twig/twig` | facultatif | `cache_tag()` |
| `psr/log` | facultatif | Une purge refusée journalisée plutôt que lancée ; le `logger` du conteneur |
| `symfony/messenger` | facultatif | Les étiquettes recueillies dans le message d'un worker, purgées une fois qu'il est traité |
| `symfony/console`, `symfony/clock` | facultatif | `phil:http-cache-tags:purge-scheduled`, qui lit l'heure de l'horloge PSR-20 |
| `symfony/cache` | facultatif | La dernière réussite de cette commande, gardée dans `cache.app` |

```sh
composer require phil/http-cache-tags-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\HttpCacheTagsBundle\PhilHttpCacheTagsBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_http_cache_tags.yaml
phil_http_cache_tags:
    header: xkey                 # xkey (Varnish), cache-tag (Cloudflare) or surrogate-key (Fastly)
    purger: varnish              # none, varnish or cloudflare
    varnish:
        urls: ['http://varnish']
        header: xkey-purge       # xkey-softpurge serves withdrawn content for a while: see Purging
    cloudflare:
        zone: '%env(CLOUDFLARE_ZONE)%'
        token: '%env(CLOUDFLARE_TOKEN)%'
    http:
        client: http_client      # the HTTP client of the purgers
        timeout: 5.0             # the longest wait for a byte of an answer, in seconds
        max_duration: 10.0       # the longest purge call, in seconds
    invalidate_entities: true    # tags of the entities a Doctrine flush changes
    context:
        cookie: phil_cache_context   # the cookie of the context fingerprint
        max_variants: 32             # how many variants of a page the contexts may make, 1 to 1024
```

`purger: varnish` sans URL, ou `purger: cloudflare` sans zone ni jeton, est refusé à la construction du conteneur. Un
service `CacheTagPurger` propre à l'application, déclaré comme alias, remplace celui qui est configuré. L'empreinte de
contexte est clé de `framework.secret`.
