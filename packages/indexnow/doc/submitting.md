# Submitting

## What is queued

`IndexNow::queue()` takes a `PagePublished` or a `PageRetired` and queues the page's canonical address when all of
these hold:

| Condition | Why |
|---|---|
| The event says the page may be indexed | A page marked `noindex` is never told, online or retired. |
| A declared site has the address's host | The engines take only the addresses of the host the key belongs to. |
| The site's key vouches for the address | A key file in a folder vouches for the addresses under that folder only, of the same scheme and port. |
| The queue holds fewer than 100 000 addresses | An endpoint down for long must not fill the memory; a full queue logs a warning. |

A retired page is told like a published one: the engines come back, find it gone and drop it. Only the canonical
address is ever told, since that is what the events carry; a copy served at another address is not.

`queueUrl()` queues an address the application knows changed without an event, under the same conditions. Both
answer whether the address is queued. An address already queued stays once, however many times it comes back.

## The requests

`flush()` submits the queued addresses:

- one request per host, with that site's key, and its key location when the file is not at the root;
- 10 000 addresses at most per request, the limit of the protocol; more make several requests;
- each address once, written in its canonical form.

The body is the JSON the protocol names, posted in UTF-8:

```json
{"host":"example.org","key":"a1b2c3d4e5f6a7b8","urlList":["https://example.org/fr/news/opening"]}
```

`HttpSubmissionSender` follows no redirect and waits ten seconds at most by default, for each request.

## The answers

Each request ends in a `SubmissionResult`: the host, the count of addresses, the `Outcome` and the status code.

| Status | `Outcome` | Taken | Next |
|---|---|---|---|
| 200 | `Accepted` | yes | — |
| 202 | `KeyPending` | yes, the key file still to be checked | — |
| 400 | `BadRequest` | no | dropped |
| 403 | `KeyInvalid` | no: the key file is missing or does not hold the key | dropped |
| 422 | `UrlsRefused` | no: an address is not of the host, or not vouched for | dropped |
| 429 | `Throttled` | no | queued again |
| other | `Failed` | no | queued again |
| none | `Unreachable` | no | queued again |

What is queued again goes with the next flush of the same process, after the addresses that were waiting. What is dropped
would be refused again: the log tells the application what to fix, a key file most of the time.

Every request goes to the same endpoint, so a flush stops at the first `Throttled` or `Unreachable`: the rest stays
queued, without a request nor a result. The next call tries again at once: a process that lasts, as a Messenger worker,
waits before it flushes again when a result `isRetryable()`. `phil/indexnow-bundle` does it.

## When to flush

The queue gathers the changes of a burst so they make one request. It lives in the memory of the process: the process
that queued the addresses flushes them, and what is still queued when it ends is lost. The application chooses when:

- once each response is sent, from the `kernel.terminate` event of Symfony, so the visitor never waits for it;
- at the end of a console command that publishes pages;
- in the Messenger worker whose handlers publish them, after a message.

A scheduled task is another process, whose queue is empty: it finds the pages changed since its last run itself, gives
each to `queueUrl()`, then flushes. It gathers more changes and makes fewer requests.

`phil/indexnow-bundle` flushes after each response, each console command and each message a Messenger worker
handles.

The engines ask that the same address not be submitted many times a day: a flush every few minutes is enough.

## The log

Each request writes one line: `info` when the endpoint took the addresses, `warning` otherwise, with the context
`host`, `urls` (the count), `outcome` and `status`. Neither the addresses nor anything of a visitor is logged.
