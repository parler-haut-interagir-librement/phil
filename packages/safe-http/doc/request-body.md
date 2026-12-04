# Reading a request body

The other direction: a site that another site posts to — a payment processor's webhook, a terminal's notification, a
pushed security event, a report of leaked tokens — must read that body before it can verify it, and anyone can post.
`Request::getContent()` builds the whole body in memory, however long; a ceiling checked afterwards comes too late,
and a `Content-Length` checked first can be absent, false, or replaced by a chunked transfer.

```php
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;

try {
    $payload = RequestBody::read($request, 1_048_576);
} catch (RequestBodyTooLarge) {
    return new Response('', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
}

// $payload is at most 1 MiB: verify its signature, then decode it.
```

## What it does

1. The ceiling lies between 1 byte and `Limits::MAX_BYTES` (64 MiB); outside, `InvalidLimits`.
2. A `Content-Length` made of digits that declares more than the ceiling is refused with
   `RequestBodyTooLarge::declared()` before a byte is read. The length is compared as text, leading zeros left out, so
   that no length is too long for an integer. A header absent, empty or of other characters declares nothing.
3. The stream of the body is read to one byte past the ceiling and no further, whatever the header said; one byte
   past is `RequestBodyTooLarge::read()`. A body already read by `getContent()` is read again from the string the
   request keeps, under the same ceiling.

`RequestBodyTooLarge` carries the ceiling in `$maxBytes`; its message names the ceiling, never a byte of the body. The
caller chooses the answer: a `413` most often, the error format of its protocol otherwise.

## What it does not cover

- The ceiling of the server and of the proxy in front of it: PHP-FPM, FrankenPHP or nginx may already hold the body
  before PHP runs. Set them as well (`client_max_body_size`, `post_max_size`).
- The forms: Symfony parses an `application/x-www-form-urlencoded` or `multipart/form-data` body into
  `$request->request` before any controller; `RequestBody` reads a raw body, JSON, a JWT or text.
- The time a slow client takes to send its body: that is the server's to bound.
