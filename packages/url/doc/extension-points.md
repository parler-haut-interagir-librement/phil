# Extension points

The library is plain PHP and declares no service. What an application adds is kinds of address, and the hosts of
its own services.

## `UrlType`

`Phil\Url\UrlType` — a kind of address is a case of an enum implementing it. See [Kinds of address](kinds.md).

| Method | Contract |
|---|---|
| `accepts(Url $url): bool` | Whether the address, already normalised, is of that kind; reads its host and path through `Url`, never fetches it |

An enum of the application's own — a region's business registry, its government's portal — declares its most
specific cases first: detection takes the first case that accepts.

## Detection

| Point | How |
|---|---|
| Which kinds are accepted | The `EnumSet`s given to `UrlTypes::detect()` and `UrlTypes::type()`: an application's own kinds, `KnownUrlType`, or a few cases of either |
| Which kind wins | The order of the sets: the application's before `KnownUrlType`, so that its kinds win over `Website` and over `Mastodon`'s reading of `/@name` |
| Refusing an address of no listed kind | Leave out the catch-all `Website` |

A kind is kept by its enum class and case wherever an address is stored with it: renaming or removing a case the
data still name is a migration of the data.

## Service hosts

`Phil\Url\ServiceHosts` — the hosts on which `ServiceUrl` reads an address, from the application's configuration. See
[Service addresses](service-addresses.md).

| Point | How |
|---|---|
| Which hosts are services | The arguments of `new ServiceHosts(...)`: names without a domain, names of a private zone, IP addresses; 256 at most |
| Where the list comes from | A parameter or an environment variable, never a form or a request |
| Sharing it | One instance for the application: it is immutable and keeps nothing between requests |

## Redirects, tracking and public suffixes

See [Redirects, tracking, campaigns and public suffixes](links-and-redirects.md).

| Point | How |
|---|---|
| Where a form may redirect | The origins given to `new TrustedRedirects([...])`, from the configuration, never from a request |
| Which parameters are tracking | `TrackingParameters::with(...)` adds names to ours; `new TrackingParameters($names, $prefixes)` replaces them |
| Where the public suffixes come from | The file the application downloads from publicsuffix.org and keeps up to date, read by `PublicSuffixList::fromFile()` |
