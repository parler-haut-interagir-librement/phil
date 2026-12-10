# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `SearchConsoleClient` | Reads the properties, the search analytics, the sitemaps, and the inspection of one address |
| `Property` | A domain property or an address prefix, and the addresses it covers |
| `Site` | A property of the account, with its `PermissionLevel` |
| `PermissionLevel` | Owner, full user, restricted user or unverified; whether the account may read |
| `SearchAnalyticsQuery` | The days, dimensions, type of search, filters, counting, data state and page of a report |
| `DateRange` | Days in Search Console's time zone, both ends included |
| `Dimension` | Query, page, country, device, search appearance, date or hour |
| `Filter`, `FilterOperator` | A condition on a dimension: equality, containment or an RE2 regex |
| `SearchType` | Web, image, video, news, Discover or Google News |
| `Aggregation` | Counting by property, by page, by News Showcase panel, or Google's choice |
| `DataState` | Final days only, or the latest too, by the day or the hour |
| `SearchAnalyticsReport` | One page of rows, how Google counted them, and the first day or hour not final |
| `Row` | A row's keys by dimension, clicks, impressions, click rate, position, and whether it is provisional |
| `Sitemap`, `SitemapContent` | A sitemap submitted, its state, and what it lists of each kind |
| `UrlInspection` | What the index knows of one address |
| `CrawlBlock` | The rule that keeps a page out: robots.txt, a meta tag or a header, explained |
| `Contract\AccessTokenProviderInterface` | Gives the access token of each request |
| `Contract\TokenGrantInterface` | The fields of a token request |
| `Auth\GoogleTokens` | Tokens from Google's token endpoint, kept until they nearly expire |
| `Auth\ServiceAccount` | A service account read from its JSON key, signing its assertions |
| `Auth\RefreshToken` | A person's consent, as an OAuth client and a refresh token |
| `Auth\StaticAccessToken` | A token the application got by its own means |
| `Exception\SearchConsoleException` | Every exception of the package |
| `Exception\InvalidQuery`, `Exception\InvalidCredentials` | Values refused before any request |
| `Exception\TokenRefused`, `Exception\RequestFailed` | Errors Google answered |
| `Exception\Unreachable`, `Exception\UnreadableAnswer` | No answer, or one the package cannot read |
