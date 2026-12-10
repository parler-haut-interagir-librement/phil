# Sitemaps and inspection

## Sitemaps

`sitemaps()` lists the sitemaps submitted for a property; given the address of a sitemap index of the property, the
sitemaps that index lists. Each `Sitemap` gives its address, its type, when it was submitted and last read, whether
Google is still reading it (`pending`), whether it is an index, its counts of warnings and errors, and its contents: for
each kind — web pages, images, videos, news — the addresses submitted and, when Google still says so, those indexed.
`isHealthy()` is true when Google found neither a warning nor an error.

The package only reads: it submits and deletes no sitemap.

## Inspecting one address

```php
$inspection = $client->inspect($property, 'https://example.com/blog/post', 'fr-CA');

$inspection->isIndexed();           // the verdict is PASS
$inspection->blockedBy()?->explain(); // the rule that keeps the page out, and where to change it
$inspection->canonicalDiffers();    // Google chose another canonical address than the page declares
```

The address must be one of the property's, read by phil/url; the language of Google's messages, a BCP 47 tag, is
optional. `UrlInspection` keeps the states as Google names them — `verdict`, `coverageState`, `robotsTxtState`,
`indexingState`, `pageFetchState` —, the last crawl and as whom (`MOBILE`, `DESKTOP`), the canonical addresses the
page declares and Google chose, the sitemaps and pages that link to the address, and the link to the same inspection in
Search Console.

### Why a page is not indexed

`blockedBy()` names the rule that keeps the page out, robots.txt first, since a page Google may not crawl hides the
other rules:

| `CrawlBlock` | When | Where to change it |
|---|---|---|
| `RobotsTxt` | robots.txt disallows the page: Google does not crawl it | The `Disallow` rule of robots.txt that matches its path |
| `MetaTag` | `<meta name="robots" content="noindex">`: Google crawls it and leaves it out | The page's tag |
| `HttpHeader` | `X-Robots-Tag: noindex`: Google crawls it and leaves it out | The header the server sends |

`explain()` says it in a sentence an administrator reads. Null means no such rule: a page may still be left out for
another reason, which `coverageState` gives in Google's words.

### One at a time

Google counts inspections, about 2,000 a day and 600 a minute for a property, and means them for one address at a
time, from an administration page. The package offers no bulk inspection.
