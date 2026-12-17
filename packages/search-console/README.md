# phil/search-console

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/search-console/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/search-console)

**Read Google Search Console for any site: clicks and positions by query, page, country or day, provisional days
marked, sitemaps, and an address's index status.**

phil/search-console reads the Search Console API for the properties an account can read, whatever the site: a domain
property, `sc-domain:example.com`, or an address prefix, `https://example.com/blog/`. It gives the search analytics —
clicks, impressions, click rate and average position, grouped by query, page, country, device, search appearance, day
or hour —, the sitemaps submitted and what Google found in them, and what the index knows of one address: its verdict,
whether robots.txt or a `noindex` keeps it out, and which canonical address Google chose.

Google keeps sixteen months of figures, gives 25,000 rows a page, and leaves out the rarest queries for privacy. The
package reads page after page, marks provisional the rows of the days Google has not closed, so that an application
copying them each day replaces them at its next copy, and keeps every key as Google gives it: a page address is not
normalized, a query not folded, a hidden query not guessed.

It only reads. It asks for the `webmasters.readonly` scope, submits no sitemap, adds no property and offers no bulk
inspection, which Google's quotas would not allow. It authorizes as a Google Cloud service account, which the site
owner adds as a user of the property, or with the refresh token of a person who allowed the application to read their
Search Console; the keys and tokens are never shown. Each request goes through phil/safe-http to Google's own hosts,
within time and size limits.

It is a plain PHP library. It keeps nothing: the application stores the rows, and schedules the copies.

## Status

| Part | State |
|---|---|
| `SearchConsoleClient`: properties, search analytics by page or every row, sitemaps, inspection of one address | Implemented and tested |
| `SearchAnalyticsQuery`, `Filter`, `DateRange`, `Property`: queries checked before they are sent | Implemented and tested |
| Provisional days and hours marked on each row | Implemented and tested |
| `GoogleTokens` with `ServiceAccount` or `RefreshToken`; `StaticAccessToken` | Implemented and tested |
| Answers read field by field, `UnreadableAnswer` otherwise | Implemented, tested and fuzzed |
| Bing Webmaster Tools behind the same objects | Not planned for 0.1 |
| The OAuth consent screen, storing tokens, scheduling copies | Not planned: the application's, or a bundle's |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Authorization](doc/authorization.md) | A service account or a person's consent, the tokens, and what is never shown. |
| [Search analytics](doc/search-analytics.md) | Queries, filters, pages of rows, provisional days, and copying the figures each day. |
| [Sitemaps and inspection](doc/sitemaps-and-inspection.md) | The sitemaps of a property, and what the index knows of one address. |
| [Errors and limits](doc/errors.md) | The exceptions, what is worth trying again, and the limits of each request. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/search-console symfony/http-client
```

```php
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Auth\GoogleTokens;
use Phil\SearchConsole\Auth\ServiceAccount;
use Phil\SearchConsole\DataState;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\SearchAnalyticsQuery;
use Phil\SearchConsole\SearchConsoleClient;

$tokens = new GoogleTokens(new SafeHttpClient(limits: GoogleTokens::limits()), ServiceAccount::fromJson($keyFile));
$client = new SearchConsoleClient(new SafeHttpClient(limits: SearchConsoleClient::limits()), $tokens);

$query = new SearchAnalyticsQuery(DateRange::lastDays(28, new DateTimeImmutable()), [Dimension::Date, Dimension::Query], dataState: DataState::All);

foreach ($client->rows(Property::of('sc-domain:example.com'), $query) as $row) {
    // $row->key(Dimension::Query), $row->clicks, $row->impressions, $row->ctr, $row->position, $row->provisional
}
```

## Requirements

PHP 8.5 or later with `ext-ctype`, `ext-json`, `ext-mbstring`, `ext-openssl` and `ext-sodium`; `phil/safe-http` 0.3,
`phil/url` 0.1, `psr/clock` 1, and Symfony's HTTP client, which phil/safe-http reads through.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
