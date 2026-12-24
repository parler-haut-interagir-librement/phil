# Testing

```sh
vendor/bin/phpunit packages/safe-http/tests
```

| Area | What is covered |
|---|---|
| `Limits`, `ReadRule` | The defaults, each bound and the value past it, headers on two lines or with a control character |
| `AddressGuard` | Addresses normalised; IP addresses in every spelling, credentials, port 0, other schemes, single labels and lengths refused; redirects absolute, relative, without a scheme and with `..`; redirects to other schemes refused; redirects from HTTPS to HTTP refused, to the same host and to another, the addresses cut and shown without user information, query or fragment in the message; redirects from HTTP to HTTPS and of the same scheme followed |
| `SafeHttpClient`, `SafeResponse` | The limits in each request, the body cut at its bytes or after its mark — split between two chunks too —, a chunk larger than the bytes left cut before it joins the body, the peak of memory near the bytes allowed, the headers bounded in bytes and in count, counted as they arrive and once all in, bodies of other types not read, error statuses as answers, `HEAD`, each kind of redirect followed and checked, each kind refused from HTTPS to HTTP before the HTTP address is requested and followed from HTTP to HTTPS, a relative redirect from HTTPS kept on HTTPS, the count of redirects, hosts that resolve to the loopback, a private network or the metadata endpoint refused at the start and at a redirect, transport errors, the whole duration across redirects, `reset()`, the media type and the character set read the same under a UTF-8 locale |
| `send()` | Methods in capitals, `CONNECT`, `TRACE` and other texts refused before any request; header names, digits-only names, reserved headers and values refused, the headers bounded in bytes and in count and the body in bytes, at the bound and past it; private addresses refused; each kind of redirect refused to a request with a body or of another method; redirects followed by `GET`, `HEAD` and `OPTIONS`; headers carried on the same origin and dropped on another host, scheme or port; a redirect from HTTPS to HTTP refused before the headers are sent again |
| `Retries` | The methods and the `Idempotency-Key` that allow a retry, the statuses retried, the backoff doubled up to its longest delay, a `Retry-After` in seconds or as a date for a `429` or a `503` only, an unreadable one, the bounds |
| Retries of `SafeHttpClient` | Retried until an answer, the last answer or error returned once the retries are spent, none by default, other statuses and a `POST` not retried, a `POST` with an `Idempotency-Key` retried, the waits added up on a `MockClock`, a `Retry-After` or a backoff past the whole duration not waited, private addresses and headers past the limits not retried, a retry from the address a redirect led to |
| `RequestBody` | A body under the ceiling, empty, of the ceiling itself and one byte past it, the stream read to one byte past the ceiling and no further; a `Content-Length` past the ceiling refused before a byte is read — one more, longer, larger with as many digits, with leading zeros, longer than an integer —; a length within the ceiling, zero, negative, empty, or with other characters before or after it leaving the read to decide; a body longer than its length still bounded; the bounds of the ceiling; a body already read as text |
| `HtmlGuard` | Pages whose tree would take too much, by formatting elements, nesting, attributes, end tags the parser ignores or hidden in a comment; ordinary pages without their optional end tags, with scripts and drawings; pages whose tags are uncertain; the exact bound of each kind of tag; the tree of an accepted page within its budget |

The tests use Symfony's `MockHttpClient` and fixed addresses: no test resolves a name or opens a connection.

## Fuzzing

The target `safe-http-addresses` gives the guard addresses and redirects nobody wrote, from the seeds of
`tests/Fuzz/corpus/safe-http-addresses`: the first line as an address, the second as a redirect from a known address.
Each gives an address that reads back as itself, or `RefusedAddress`, never another exception.

The target `safe-http-request-body` gives `RequestBody::read()` ceilings, lengths and bodies nobody wrote, from the
seeds of `tests/Fuzz/corpus/safe-http-request-body`: the first word of the first line picks the ceiling, the rest of
that line is the `Content-Length`, and the other lines are the body. Each gives the body itself when it fits and no
length declares more, or `RequestBodyTooLarge` carrying the ceiling, never another exception.

The target `safe-http-retry-after` gives `Retries::delay()` values of `Retry-After` nobody wrote, from the seeds of
`tests/Fuzz/corpus/safe-http-retry-after`, for a `429`, a `503` and a `502`. Each gives a finite wait from 0 seconds,
the backoff of the `502` within the longest delay, never an exception. It found that a NUL byte made PHP's date parser
throw: the shape of an HTTP date is now checked first.

The target `safe-http-html-guard` gives `HtmlGuard` pages nobody wrote, from the seeds of
`tests/Fuzz/corpus/safe-http-html-guard`: the first line starts the page, the rest is repeated 200 times. The tree of
an accepted page is built, and takes no more than twice the memory it was accepted for.

```sh
composer fuzz -- safe-http-addresses
composer fuzz -- safe-http-html-guard
composer fuzz -- safe-http-request-body
composer fuzz -- safe-http-retry-after
```
