# Reference

| Type | Kind | Role |
|---|---|---|
| `Phil\SitemapBundle\PhilSitemapBundle` | `AbstractBundle` | The `phil_sitemap` configuration and the services |
| `…\Infrastructure\DependencyInjection\SitemapServices` | `final class` | Registers the services and the provider tag |
| `…\Contract\ImageVisibility` | interface | `isPublic(string $location)`: whether an image, by its address, may still be listed |
| `…\Contract\ExcludableFromSitemap` | interface | `isExcludedFromSitemap()`: a published page an editor left out of the sitemap |
| `…\Infrastructure\Sitemaps` | `final readonly class` | Builds the sitemap: the providers, then the event, each page through `PublicImages` |
| `…\Infrastructure\PublicImages` | `UrlContainer` | Keeps of each page the images every `ImageVisibility` holds public |
| `…\Infrastructure\PopulateSitemap` | event | `urls`, `section`, `addRecord($record, $url, $section)` |
| `…\Infrastructure\SitemapRecords` | `final class` | `add($urls, $record, $url, $section)`: the page of a record, unless its `HasIndexingConsent` or its `ExcludableFromSitemap` keeps it out of the sitemap |
| `…\Infrastructure\Routing\RouteUrlProvider` | `UrlProvider` | The `sitemap` option of routes |
| `…\Infrastructure\Routing\InvalidRouteOption` | `InvalidArgumentException` | A route option that makes no page |
| `…\Infrastructure\Http\SitemapController` | controller | `index($request)` and `file($request, $name)`, with their cache headers |
| `…\Infrastructure\Http\RobotsController` | controller | `/robots.txt`: the groups, then the `Sitemap` line of the host asked |
| `…\Infrastructure\Console\DumpSitemapsCommand` | command | `phil:sitemap:dump` |

## Services

| Id | When |
|---|---|
| `Phil\SitemapBundle\Infrastructure\Routing\RouteUrlProvider` | With `route_options`; every autoconfigured provider is tagged after it |
| `Phil\SitemapBundle\Infrastructure\Sitemaps` | Always; public |
| `Phil\SitemapBundle\Infrastructure\Http\SitemapController` | Always; public |
| `Phil\SitemapBundle\Infrastructure\Http\RobotsController` | Always; public |
| `Phil\SitemapBundle\Infrastructure\Console\DumpSitemapsCommand` | Always |

## Constants

| Constant | Value |
|---|---|
| `SitemapServices::PROVIDER_TAG` | `phil_sitemap.url_provider` |
| `SitemapServices::IMAGE_VISIBILITY_TAG` | `phil_sitemap.image_visibility` |
| `SitemapServices::MAX_PER_FILE` | `50000` |
| `RobotsController::ROUTE` | `phil_sitemap_robots` |
| `SitemapController::INDEX_ROUTE` | `phil_sitemap_index` |
| `SitemapController::FILE_ROUTE` | `phil_sitemap_file` |

The types of pages and sections are `phil/sitemap`'s: see its reference.
