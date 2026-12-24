# phil/indexnow

**Tells search engines through IndexNow which pages went online, changed or went offline, so they come back soon
instead of at their next crawl.**

phil/indexnow listens to the `PagePublished` and `PageRetired` events of `phil/publishing` and submits the canonical
address of each page to an IndexNow endpoint, which shares it with every engine that takes part: Bing, Yandex, Seznam,
Naver and the others. Google does not read IndexNow; its sitemap is enough for it.

- Only the **canonical address** of a page is told, and only when it **may be indexed**: a page marked `noindex` never
  is. A retired page is told too, so the engines find it gone.
- Each **host** has its own **key**, served as a text file on that host; a site on two hosts is two sites, submitted
  apart. A key file in a folder vouches only for the addresses under that folder.
- The addresses are **queued, each once**, then submitted together on `flush()`: one request per host and per 10 000
  addresses. A burst of edits to one page makes one address in one request.
- What the endpoint could not take for now — busy, failed, out of reach — stays queued for the next flush of the same
  process, and a flush stops at an endpoint that is busy or out of reach; what it
  refused for what it holds is dropped. Each request is **logged** with its host, its count of addresses and the
  answer, never anything of a visitor.

It is a plain PHP library on `phil/publishing`, `phil/url`, `psr/log` and Symfony's HTTP client contracts. It
dispatches nothing and stores nothing: the queue lives in the memory of the process, which flushes it once its work is
over, the request answered or the command run. The application serves the key file from its own route. In a Symfony application, `phil/indexnow-bundle` does both:
it serves the key file and flushes once the response is sent.

## Status

| Part | State |
|---|---|
| `Key` and `Site`: one key per host, at the root or in a folder; `Key::generate()` | Implemented and tested |
| `IndexNow`: queue each address once, flush by host in requests of 10 000 at most, keep what to retry | Implemented and tested |
| `IndexNowListener` on `PagePublished` and `PageRetired`, indexable pages only | Implemented and tested |
| `HttpSubmissionSender` over Symfony's HTTP client, no redirect, bounded wait | Implemented and tested |
| `Outcome` read from the status codes of the protocol; a log without visitor data | Implemented and tested |
| The key file served by `IndexNow::keyFile()` | Implemented and tested |
| A fuzz target on keys, sites and submissions | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing and building the service. |
| [Submitting](doc/submitting.md) | What is queued and when, the requests, the answers, retries and the log. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and testing code that submits. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/indexnow symfony/http-client
```

```php
use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\IndexNowListener;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Symfony\Component\HttpClient\HttpClient;

$indexNow = new IndexNow(
    [new Site('example.org', new Key($key))],
    new HttpSubmissionSender(HttpClient::create()),
    $logger,
);

$dispatcher->addListener(PagePublished::class, $listener = new IndexNowListener($indexNow));
$dispatcher->addListener(PageRetired::class, $listener);

// Once the response is sent, in the process that queued:
$indexNow->flush();
```

## Requirements

PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, `phil/publishing`, `phil/url`, `psr/log` and
`symfony/http-client-contracts`; an implementation of the contracts, such as `symfony/http-client`, to send.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
