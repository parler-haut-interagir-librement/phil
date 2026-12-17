# Serving and dumping

## Served

`/sitemap.xml` is the index: one entry per file, at its `/sitemap.{name}.xml` address on the host of the request,
with the latest `lastmod` of its pages. `/sitemap.{name}.xml` builds only the section the file belongs to — `news`
for `news` and for `news_1` — and answers its pages; a file the sitemap does not have is a `404`. Both are
`application/xml`.

Each answer carries what lets a cache keep it:

| Header | Value |
|---|---|
| `Cache-Control` | `public, max-age=<cache_max_age>`; private and kept by no cache when `cache_max_age` is `0` |
| `Last-Modified` | the latest `lastmod` of the pages it lists, when one has a `lastmod` |
| `ETag` | a hash of the XML |

A request that already holds the answer — `If-None-Match` or `If-Modified-Since` — gets a `304` without a body. A
reverse proxy or a CDN in front of the site then answers most crawls without the sitemap being built.

Building is what costs: the index asks every provider for every page, a file every provider of its section, and the
pages of the routes read the whole route collection, which the router loads from its resources on each request.
The router keeps the collection once loaded, for as long as it lives, so `RouteUrlProvider` asks it each time and
keeps no copy of its own: a long-running worker loads it once.
**A site in production with more than a few hundred pages dumps its sitemap** and lets the web server serve the files,
leaving the routes unimported or as a fallback.

## Cut into parts

A section is cut into numbered parts — `news_0`, `news_1` — when it has more pages than `items_by_set` or more bytes of
XML than `bytes_by_set`, uncompressed, as the protocol counts them. A file is closed before the page that would take
it past either limit: long addresses, accents encoded three bytes at a time, alternates and images reach the 50 MB long
before the 50,000 pages. The index names every part, served or dumped. The dump reports each file with its pages and
its bytes, and a part with the limit that closed it:

```text
sitemap.catalog_0.xml: 31204 pages, 52428417 bytes, cut at the bytes limit
sitemap.catalog_1.xml: 8807 pages, 14803551 bytes
```

## Dumped

```bash
bin/console phil:sitemap:dump                          # into dump_directory
bin/console phil:sitemap:dump var/sitemap --gzip
bin/console phil:sitemap:dump --base-url=https://cdn.example.com
```

| Written | |
|---|---|
| `sitemap.{name}.xml` | one per file; `sitemap.{name}.xml.gz` with `--gzip` |
| `sitemap.xml` | the index, never gzipped, pointing at the files under the base URL |
| `*.xml.br`, `*.xml.zst`, `*.xml.gz` | with `precompress: true`, the compressed copies of each XML file, for the web server |

The base URL is the router's — `framework.router.default_uri` — unless `--base-url` gives another. On the command
line the router knows no host of its own: **without `default_uri` and without `--base-url`, the command refuses to
dump**, since the index would send search engines to `http://localhost`.

Nothing is written until the sitemap is built, so a provider that fails — a database down, a bad route option — leaves
the previous dump whole. Each file is then written under a temporary name beside its place and renamed into it, the
index last: a crawler never reads half a file, nor an index naming a file not there yet. A write that fails — a full
disk, a directory not writable — stops the command with an error, removes the temporary files and keeps the previous
index. Last, the `sitemap.*.xml` files of an earlier dump the new one does not have are removed, with their `.br`,
`.zst` and `.gz` copies and those of the index, so a section gone leaves no file behind and a web server never sends
an old copy; other files of the directory stay. A deployment runs the dump once the release is in place.

## robots.txt

`/robots.txt` (RFC 9309), once its route is imported ([Installation](installation.md#routes)), gives the groups of
`robots.groups`, then the `Sitemap` line of the host asked: each domain of the site — a channel of a shop, a language
on a domain of its own — announces its own index.

```yaml
phil_sitemap:
    robots:
        groups:
            - { user_agents: ['*'], disallow: ['/admin', '/cart'] }
            - { user_agents: ['GPTBot'], disallow: ['/'] }
```

```text
User-agent: *
Disallow: /admin
Disallow: /cart

User-agent: GPTBot
Disallow: /

Sitemap: https://shop.example.ca/sitemap.xml
```

Without groups the file holds the `Sitemap` line alone, which allows everything. A group without rules is written with
an empty `Disallow`. A user agent is `*` or a product token of letters, hyphens and underscores; a path starts with `/`
or `*`; a control character is refused when the container is built, so no value adds a line of its own. The line names
the index the routes of the bundle serve, or `/sitemap.xml` at the root of the host, where the dump writes it, when
they are not imported: a site that grows from one file to many keeps announcing the same index. It is cached as the
sitemap is, for `cache_max_age`.

**Never `Disallow` a page kept out of search engines**: a robot that may not fetch a page never reads its `noindex`, and
the page can stay in the results through its links. The sitemap leaves it out, the page sends `noindex`.

## Precompressed

A web server that serves precompressed files sends `sitemap.xml.br` to a crawler that accepts Brotli, without
compressing on each request. With `precompress: true`, the dump hands each XML file to the `CompressorInterface` of
symfony/asset-mapper, which writes its copies at the strongest level, in the formats of
`framework.asset_mapper.precompress.formats` or every format the system supports:

```yaml
framework:
    asset_mapper:
        precompress:
            formats: [brotli, zstandard, gzip]

phil_sitemap:
    precompress: true
```

The copies are written beside the temporary file and renamed into place before it, so a copy is never older than its
file. A compressor that fails, a `brotli` or `zstd` command missing, stops the dump as a write that fails does. A
section already gzipped by `--gzip` is not compressed again. Caddy serves the copies with
`file_server { precompressed br zstd gzip }`.

The option needs symfony/asset-mapper, with AssetMapper on: without it, the container refuses to build.
