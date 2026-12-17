# Testing

| Area | What is covered |
|---|---|
| `PhilSitemapBundle`, `SitemapServices` | The defaults, every option, the services and their tags, autoconfiguration, what the configuration refuses |
| `RouteUrlProvider`, `Sitemaps`, `PopulateSitemap` | `true` and every key, the defaults, `now` as the build of the container, the same a day later, a date in the clock's time zone, localized routes and their alternates, one section, the event, every bad option, a route that needs parameters; the pages of the routes before those of a provider with a priority of its own |
| `PublicImages`, `SitemapRecords` | The images of a gallery made private leave its page, though each is still published, from providers and listeners; every visibility asked; a published page an editor left out |
| `SitemapController`, `DumpSitemapsCommand` | Files cut at their bytes, the index naming every part, the report saying which limit cut a part |
| `RobotsController` | The groups, an empty `Disallow`, the `Sitemap` line of the host asked, or of the dumped index without the routes, under the base path |
| A whole application | FrameworkBundle, routes with the option, a provider and a listener: the index, a section, a localized section, numbered parts, images, those of a private folder left out, `lastmod: now` and its `ETag` the same a day later, `robots.txt` on two hosts, `404`s, and the dump with `--gzip`, `--base-url` and the router's base URL, earlier files removed |

```sh
vendor/bin/phpunit packages/sitemap-bundle/tests
```

## Benchmarks

`RouteUrlProviderBench` builds the pages of 60 to 3,000 routes, with a router loaded again and with one already loaded. From the monorepo root:

```sh
composer bench -- packages/sitemap-bundle/tests/Benchmark
```
