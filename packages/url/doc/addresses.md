# Addresses

`Url::fromString()` reads an absolute web address as a browser reads it: PHP's URI extension parses it by the WHATWG
URL Standard, `Uri\WhatWg\Url`, then `Url` applies its own rules below.

| Accepted | Refused |
|---|---|
| `http` and `https`, in any case | Any other scheme, an address without one, text around it |
| A host name of labels joined by dots, international ones included | A bare name (`localhost`), a name under `.localhost` (`app.localhost`), an IP address (`http://192.168.0.1/`, `http://[::1]/`), a top-level domain of digits, an underscore, an empty label (`https://.`, `https://shop..example/`, `https://example.com../`), a label over 63 characters, a host over 253 |
| A port from 1 to 65535, a path, a query, a fragment | Port 0, spaces, a user name or a password (`https://ada@…`, `https://@…`), a third slash or a backslash before the host (`https:///path`, `https://\example.com/`) |
| 2048 characters at most, as written and once normalised | Longer: `<` written 1000 times becomes `%3C` 1000 times |

Every refusal throws `InvalidUrl`, an `UrlException`. Its message, which may reach a log, shows an address refused by
its origin alone, `/…` standing for its user information, path, query and fragment, which often hold a token or an
e-mail address, and cut to 100 characters, as `ShownAddress::of()` shows it. The address of a service the application
runs beside it, `http://whisper:8080`, is read by `ServiceUrl` for the hosts the application declares: see [Service
addresses](service-addresses.md).

An address reads the same whatever the locale of the process: the patterns name their bytes, so a `LC_CTYPE` set to
`C.UTF-8` or another UTF-8 locale, which gives PCRE its character classes, changes nothing. Whitespace is ASCII
whitespace — a tab, a line feed, a vertical tab, a form feed, a carriage return or a space; a non-breaking space is
percent-encoded like any letter outside ASCII.

## Showing an address in a message

A message or a log shows an address by `ShownAddress`: its origin alone — the scheme, the host and the port —, `/…`
standing for whatever followed. A private calendar feed, a signed link or a webhook keeps its secret in its path, its
query or its fragment; the path of a private Google Calendar feed holds an e-mail address and a token. The origin
still tells which service failed. The text is shown, never read: an address `Url` refuses is shown so too.

```php
use Phil\Url\ShownAddress;

ShownAddress::of('https://calendar.google.com/calendar/ical/ada%40example.com/private-0123/basic.ics');
// https://calendar.google.com/…
ShownAddress::of('https://example.com/');                // https://example.com/
ShownAddress::of('https://ada:secret@example.com:8443'); // https://example.com:8443/…
ShownAddress::of('mailto:ada@example.com');              // mailto:…
ShownAddress::of('/account/reset/t0k3n');                // /…
ShownAddress::in('Timeout for "https://example.com/feed?key=k3y"');
// Timeout for "https://example.com/…"
```

A root path alone, `/`, stays. A text without `//` keeps what comes before its first `/`, `\`, `?` or `#`, without
user information. Control characters are left out, and the result is cut to 100 characters. `in()` shows each address
of a text, such as the message of a transport error, and puts the text on one line.

## Localhost in development and tests

RFC 6761 keeps `localhost` and every name under `.localhost` for the loopback address, which no public page links
to: they are refused by default. An application in development, or its tests, allows them by a named argument:

```php
Url::fromString('http://localhost:8000/', allowLocalhost: true);      // http://localhost:8000/
Url::fromString('https://shop.app.localhost/', allowLocalhost: true); // https://shop.app.localhost/
```

Allowed, `localhost` is the only single name accepted: `http://127.0.0.1/`, `http://[::1]/`, `http://localhostx/` and
`http://intranet/` stay refused. The other rules — no user name, no port 0 — hold as well. Leave the argument out in
production: an address a visitor gives must not name the server itself.

## Resolving a reference

`resolve()` resolves an address written relative to this one — a link of an imported page against its base — as a
browser resolves a link, then reads the result as `fromString()` does: normalised, and refused when it is no address
`fromString()` accepts.

```php
$base = Url::fromString('https://revue.example/dossiers/hiver/');

$base->resolve('programme.pdf');       // https://revue.example/dossiers/hiver/programme.pdf
$base->resolve('../ete/');             // https://revue.example/dossiers/ete/
$base->resolve('/apropos');            // https://revue.example/apropos
$base->resolve('//cdn.example/a.js');  // https://cdn.example/a.js
$base->resolve('mailto:redaction@revue.example'); // InvalidUrl: another scheme
```

A reference longer than 2048 characters is refused before it is resolved. `allowLocalhost` is given again for a result
on `localhost`.

## Normalisation

| Read | Kept as |
|---|---|
| `HTTPS://Example.COM/Shop` | `https://example.com/Shop` — the path keeps its case |
| `https://example.com` | `https://example.com/` |
| `https://example.com:443/` | `https://example.com/` — the default port dropped |
| `https://bücher.example/` | `https://xn--bcher-kva.example/` |
| `https://example.com./?#` | `https://example.com/` — one trailing dot, empty query and fragment dropped |
| `https://example.com/a/./b/../c` | `https://example.com/a/c` — the segments `.` and `..` resolved |
| `https://example.com/a/%2e%2E/b`, `/a/.%2e/b`, `/a/%2e./b` | `https://example.com/b` — escaped dots are dots |
| `https://example.com\a\..\b` | `https://example.com/b` — a backslash is a slash, as in a browser |
| `https://example.com/a%2Fb` | `https://example.com/a%2Fb` — an escaped slash stays in its segment |
| `https://example.com/<script>"` | `https://example.com/%3Cscript%3E%22` |
| `https://example.com/thé?q=<b>#"x"` | `https://example.com/th%C3%A9?q=%3Cb%3E#%22x%22` |

The path, the query and the fragment are percent-encoded by the sets of the WHATWG URL Standard: in the path, a
space, `"`, `#`, `<`, `>`, `?`, a backtick, `{`, `}` and every character outside printable ASCII; in the query, a
space, `"`, `#`, `<`, `>`, `'` and the characters outside printable ASCII; in the fragment, a space, `"`, `<`, `>`, a
backtick and the characters outside printable ASCII. A letter outside ASCII is encoded as UTF-8. An escape already
written is kept as written, neither decoded nor put in uppercase: `%7e` and `~` are two different addresses for
`equals()`, and `%2F` is a character of its segment, never a separator, so `segments()` reads `/docs/..%2Fadmin` as
`['docs', '..%2Fadmin']`. A `..` inside the query or the fragment is text, kept as written.

`equals()` compares normalised addresses.

## Allowing paths by prefix

`path` and `segments()` give the path the browser opens, so a prefix checked on them cannot be climbed out of:
`https://example.com/docs/../admin`, `/docs/%2e%2e/admin` and `/docs\..\admin` all have the path `/admin`.

```php
use Phil\Url\Url;

function isDocumentation(string $text): bool
{
    $url = Url::fromString($text);

    return $url->isOn('example.com') && 'docs' === ($url->segments()[0] ?? null);
}

isDocumentation('https://example.com/docs/install'); // true
isDocumentation('https://example.com/docs/../admin'); // false: its path is /admin
```

Check the prefix on `Url`, never on the text it was read from.

## Reading it

| Member | Gives |
|---|---|
| `scheme`, `host`, `port`, `path`, `query`, `fragment` | The parts; `port` is `null` for the default |
| `toString()` | The normalised address |
| `display()` | As people read it: `example.com/shop` for `https://www.example.com/shop/`, `bücher.example` for `https://xn--bcher-kva.example/`; a host whose letters mix scripts or pass for another's stays in ASCII, and so does every international host without `ext-intl`, whose spoof checker vouches for the letters; the escaped letters of the path and query are shown as letters, `example.com/thé`, while an escape of ASCII, an invisible character, a space or a control stays escaped |
| `isOn(...$domains)` | Whether the host is one of these domains or under one: `m.facebook.com` is on `facebook.com` |
| `segments()` | The path's segments, empty ones dropped |
