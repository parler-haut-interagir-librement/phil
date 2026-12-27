# Scrubbing

`ErrorTracker` hands every event to the `Scrubber` before the fingerprint, the store or the alerter see it.

## What is filtered

| Where | What | Kept as |
|---|---|---|
| Headers and tags | a sensitive name | the name, with `[Filtered]` |
| The request's address | every value of the query, whatever its name | `name=[Filtered]` |
| The request's address | the fragment | dropped |
| The request's address, `Referer`, `Origin` | the segment after a declared token path prefix | `[Filtered]` |
| `Referer`, `Origin` | every value of the query, and the fragment | as for the request's address |
| Any other header whose value is an address or a path | as for the request's address | as for the request's address |
| The file of a frame that is an `http` or `https` address | as for the request's address | as for the request's address |
| Every text | an e-mail address, in any alphabet, written with `@` or `%40`, its accents as they are, escaped by JSON or encoded | `[email]` |
| Every text | the credentials of an address, with or without a password, up to the last `@` of its authority: `scheme://user:password@`, `scheme://token@` | `scheme://[Filtered]@` |
| Every text | a `Bearer`, `Basic` or `Token` credential | `Bearer [Filtered]` |
| Every text | the value of a pair with a sensitive name: `name=value`, `name: value`, `'name' => 'value'`, JSON, escaped or not; a quoted value whole | `name=[Filtered]` |

The texts are the messages, the values of the other headers and tags, and the path of the address. The frames of
files are left as they are: they hold paths and function names, never arguments. A script written in a page has that
page for its file, so the frame of a browser's error may hold the address of the page: it is filtered as one, before
the fingerprint, and two visitors with two tokens fall in one group.

An e-mail address starts where the letters that touch it start: in a language written without spaces, the words before
it are filtered with it.

A name is sensitive when it contains, case-insensitively, one of `pass`, `secret`, `token`, `jwt`, `api-key`, `api_key`,
`apikey`, `access-key`, `access_key`, `auth`, `oidc`, `assertion`, `credential`, `session`, `cookie`, `csrf`, `xsrf`,
`private-key`, `private_key`, `signature`, `card`, `cvv`, `iban`, `ssn`. `Authorization`, `Cookie`, `Set-Cookie`,
`X-Api-Key`, `X-Csrf-Token` and `user_password` are filtered; so is a name such as `author`, on the safe side.

## Fields of the application

```php
use Phil\ErrorTracking\Scrubber;

$scrubber = new Scrubber(['birth_date', 'x-tenant-secret']);
```

Each field is matched like the defaults, as a case-insensitive part of a name.

## Tokens in the path

A token in the path, such as the one of `/reset-password/reset/{token}`, survives the filtering of the query. The
routes that carry one are declared, by the prefix the token follows:

```php
use Phil\ErrorTracking\Scrubber;

$scrubber = new Scrubber([], ['/reset-password/reset/', '/invitation/']);

$scrubber->url('https://example.com/reset-password/reset/a1b2c3?lang=fr');
// https://example.com/reset-password/reset/[Filtered]?lang=[Filtered]
```

- A prefix is one or more path segments between slashes. Anything else (`reset`, `/reset`, `shop/reset/`) throws
  `InvalidOption`.
- A prefix matches where the path starts only, after the scheme and the host, without regard to case:
  `/shop/reset-password/reset/x` is not under `/reset-password/reset/`.
- Where one declared prefix starts another (`/p/` and `/p/x/`), the segment after each is filtered: `/p/x/abc`
  becomes `/p/[Filtered]/[Filtered]`.
- The request's address, `Referer`, `Origin`, any other header that holds an address or a path, and the file of a
  frame that is an address are filtered this way; a message is not, being free text.

## The headers

`RequestSummary` keeps the headers of `RequestSummary::DEFAULT_HEADERS` only: `Accept`, `Accept-Language`,
`Content-Length`, `Content-Type`, `Host`, `Origin`, `Referer`, `User-Agent` and `X-Requested-With`. Every other one is
dropped, a proxy, an access service or a script being free to add tokens and addresses under any name. The caller names
the others it wants, which the scrubber then filters:

```php
use Phil\ErrorTracking\RequestSummary;

$summary = RequestSummary::anonymized($method, $url, $route, $headers, $clientAddress, $anonymizer, ['X-Request-Id']);
```

## The client's address

The scrubber never sees a raw address: `RequestSummary::anonymized()` has already turned it into what a strategy of
`phil/ip-anonymizer` keeps — a truncated address, a keyed digest, a network. The headers through which proxies pass on
the raw address — `Forwarded`, `X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP`, `True-Client-IP`, `X-Client-IP`
and the others of `RequestSummary::CLIENT_ADDRESS_HEADERS` — never reach it either: `RequestSummary` drops them, even
when the caller names them.

The texts are not searched for addresses: a message that quotes the address of a server, such as a database that does
not answer, keeps it.

## What the scrubber cannot know

A message that holds a name, a postal address or an identifier of the application in plain words keeps it, past the
patterns above. Messages that the application writes itself are the place to leave personal data out.
