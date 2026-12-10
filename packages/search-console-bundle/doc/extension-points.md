# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the figures elsewhere | Implement `Domain\Contract\FigureStoreInterface` and alias it to your service |
| Give the access tokens of a consent the application stores | Implement `Phil\SearchConsole\Contract\AccessTokenProviderInterface` and name the service in `token_provider` |
| Send the requests through another HTTP client | Name a service of the Symfony HTTP client in `http_client`; `phil/safe-http` still checks every request |
| Say what yesterday is in tests | Name a PSR-20 clock service in `clock` |
| Copy a property at another time | Send `Application\Message\CopySearchConsole` on a bus, or call `DailyCopy::copy()` |
| Read the figures in the application | Call `FigureStoreInterface::days()` and `rows()` |
| Read what the copy does not | Get the library's client of a property from `Properties::client()`: sitemaps, inspection of an address |

A store replaces a day whole — its totals and its rows together —, gives the latest day whose totals are final, the
totals of a range in the order of the days, and the rows of a day the most clicked first, then the most seen.
