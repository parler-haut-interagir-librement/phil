# Installation

```sh
composer require phil/safe-http
```

| Package | Version | Used for |
|---|---|---|
| PHP | 8.5 or later, with the mbstring and URI extensions | The messages of the exceptions, the resolution of redirects |
| `phil/url` | ^0.1.6 | The addresses |
| `symfony/clock` | ^8.2 | The waits between two attempts, and the date of a `Retry-After` |
| `symfony/http-client`, `symfony/http-client-contracts` | ^8.2, ^3.6 | The transport and `NoPrivateNetworkHttpClient` |
| `symfony/http-foundation` | ^8.2 | `IpUtils`, the private ranges |
| `symfony/service-contracts` | ^3.6 | `ResetInterface` |

In a Symfony application, register one client per use, each with its limits, and tag it `kernel.reset` with the method
`reset`:

```php
$services->set('app.feed_client', SafeHttpClient::class)
    ->args([null, inline_service(Limits::class)->args([5.0, 20.0, 4_194_304, 3, 'ExampleBot/1.0 (+https://example.com/bot)'])])
    ->tag('kernel.reset', ['method' => 'reset']);
```

With `null`, the client builds its own transport, which carries no credentials. A transport passed in its place must
not either: the application's `http_client`, or a scoped client, may set an `Authorization`, a `Cookie` or another key
for every request. `SafeHttpClient` keeps the request's own headers, and the `Authorization`, `Cookie`, `auth_basic`,
`auth_bearer` and `auth_ntlm` the transport sets by default, on the origin of the first address, but it cannot know the
other headers of a transport: those would reach every host read.

Each host is resolved by a `HostResolver`, within the whole duration of the read, and its address is checked and pinned
for the connection. `SystemResolver`, the default, asks the system, which PHP cannot stop: bound it with the system's
own options (`options timeout:1 attempts:2` in `resolv.conf`), or pass a resolver that stops at the timeout it is given.
A lookup that uses up the whole duration ends the read before any connection.
