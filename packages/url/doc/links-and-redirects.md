# Redirects, tracking, campaigns and public suffixes

## Trusted redirects

A form that sends its visitor on once it is sent — a login page with `?next=/account`, a contact form with a
`_target_path` — must not follow whatever address the request carries: that is the open redirect a phishing message
uses to borrow the site's name (OWASP ASVS 5.1.5). `TrustedRedirects` follows a target only to the page's own origin or
to the origins the application trusts:

```php
use Phil\Url\TrustedRedirects;
use Phil\Url\Url;

$redirects = new TrustedRedirects(['https://shop.example.com']);
$page = Url::fromString('https://example.com/login');

$redirects->target('/account', $page);                     // https://example.com/account
$redirects->target('https://shop.example.com/cart', $page); // https://shop.example.com/cart
$redirects->target('https://evil.example/', $page);        // null
$redirects->target('//evil.example/', $page);              // null
$redirects->targetOr($next, $page, Url::fromString('https://example.com/')); // the target, or the home page
```

The target is resolved against the page exactly as the browser resolves the `Location` header, so the tricks that pass
a naive `str_starts_with($target, '/')` are caught: `//evil.example`, `/\evil.example`, a tab or a new line between the
slashes, `javascript:`, `data:`. `https:evil.example` is a relative path to a browser, and stays on the site. An origin
matches whole — scheme, host and port —: `https://example.com` trusts neither `http://example.com` nor
`https://shop.example.com`. A trusted origin names no path, query or fragment. `trusts()` answers for an absolute
address alone, for an `Access-Control-Allow-Origin` or a `postMessage`.

## Tracking parameters

`withoutTracking()` takes the tracking parameters out of an address, for a link saved in a record: a link kept in a
member's page should not carry the tracking of whoever shared it.

```php
Url::fromString('https://example.com/news?id=42&utm_source=newsletter&fbclid=IwAR0')->withoutTracking();
// https://example.com/news?id=42
```

The list, `TrackingParameters`, is ours and short: the campaign parameters `utm_*` and the click identifiers of the
large advertising networks and mailers (`fbclid`, `gclid`, `msclkid`, `mc_eid`…), never a parameter a site needs to
show its page. Names compare in lowercase, their escapes decoded. Every other parameter stays as written, in its order;
the empty ones between two `&` go with the tracking ones. An address without a tracking parameter is returned as it
is. An application adds its own names with `TrackingParameters::with('ref')`, or replaces the list with
`new TrackingParameters($names, $prefixes)`.

## Campaign links

The inverse, for the site's own links: `withCampaign()` tags an address with the five `utm_*` parameters that Google
Analytics, Plausible and Matomo read.

```php
use Phil\Url\Campaign;

$url->withCampaign(new Campaign('newsletter', 'email', 'fall-2026', content: 'button'));
// https://example.com/inscription?lang=fr&utm_source=newsletter&utm_medium=email&utm_campaign=fall-2026&utm_content=button
```

The `utm_*` parameters already there are replaced, the others kept before them, the fragment kept after. Values are
trimmed and in lowercase, so that `Newsletter` and `newsletter` count as one source; source, medium and name are
required, none longer than 100 characters, none with a control character. A tagged address longer than 2048 characters
is refused.

## Public suffixes

`PublicSuffixList` reads the Public Suffix List of Mozilla, which the application downloads from
<https://publicsuffix.org/list/public_suffix_list.dat> and keeps up to date: the package ships no copy, which would age
between two releases.

```php
use Phil\Url\PublicSuffixList;

$suffixes = PublicSuffixList::fromFile('var/public_suffix_list.dat');
$suffixes->publicSuffix(Url::fromString('https://shop.example.co.uk/'));      // co.uk
$suffixes->registrableDomain(Url::fromString('https://shop.example.co.uk/')); // example.co.uk
$suffixes->registrableDomain(Url::fromString('https://co.uk/'));              // null
$suffixes->sameSite(Url::fromString('https://ada.github.io/'), Url::fromString('https://eve.github.io/')); // false
```

The rules are matched as the list's own algorithm says: the longest rule wins, a wildcard `*.ck` matches one label, an
exception `!www.ck` wins over every rule and gives back its first label, and a host no rule matches has its last label
for suffix. The ICANN and the private sections both count: `github.io` is a suffix, so two of its pages are two sites.
`isOn()` compares domains as written; `sameSite()` is the check to use when two hosts must belong to one owner.

Reading the whole list, some 10,000 rules, takes about 2.6 ms; a question asked of it, about 1.5 µs. Keep one
`PublicSuffixList` as a service, built only when a page needs it.

## Measuring the normalisation

The benchmark `UrlBench::benchImport` reads and cleans the addresses of an import: plain and international hosts,
uppercase, default ports, dot segments, tracking parameters. On an Apple Silicon development machine, with `ext-intl`, a typical address
takes about 1.5 µs to read and 2.6 µs to read and clean; an international host about 2 µs; a query of 100 parameters
about 11 µs to read and 51 µs to clean. An import of 100,000 links spends well under a second on them: there is no
need for a cache, nor for `league/uri`. See [testing.md](testing.md#benchmarks).
