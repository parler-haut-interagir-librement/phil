# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a network: the server's answers are given by Symfony's
`MockHttpClient`, from those of RFC 6578 and RFC 6352 and those servers are known to give, a truncated answer, an
expired token, a write answered without an entity tag. In the monorepo, Infection holds the package at 100 % of
covered mutants.

## Fuzz targets

| Target | Reads |
|---|---|
| `contact-sync-vcard` | vCards nobody wrote: a reading or `UnreadableVCard`, never another exception nor a warning; a card written back and read again keeps the same lines. |
| `contact-sync-answers` | WebDAV answers nobody wrote, as a synchronization report and a multiget report: a page, cards or `CardDavError`, and every path read stays in the book. |

```sh
vendor/bin/phil-dev fuzz contact-sync-vcard contact-sync-answers --budget=60
```

Their seeds are in `tests/Fuzz/corpus/<target>`.
