# Installation

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the bundle declares |
| `symfony/dependency-injection`, `symfony/config`, `symfony/http-kernel` | ^8.2 | The bundle class, its configuration, the listeners |
| `doctrine/orm` | optional | Tags invalidated at each flush |
| `symfony/http-client` | optional | Purging Varnish or Cloudflare |
| `twig/twig` | optional | `cache_tag()` |
| `psr/log` | optional | A refused purge logged rather than thrown; the container's `logger` |
| `symfony/messenger` | optional | Tags gathered in a worker's message purged once it is handled |
| `symfony/console`, `symfony/clock` | optional | `phil:http-cache-tags:purge-scheduled`, which reads the time from the PSR-20 clock |
| `symfony/cache` | optional | The last successful run of that command, kept in `cache.app` |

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

`purger: varnish` without URLs, or `purger: cloudflare` without a zone and a token, is refused when the container is
built. A `CacheTagPurger` service of the application's own, aliased, replaces the configured one. The context
fingerprint is keyed by `framework.secret`.
