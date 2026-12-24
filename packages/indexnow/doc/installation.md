# Installation

```sh
composer require phil/indexnow symfony/http-client
```

The package needs PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, and installs `phil/publishing`, `phil/url`,
`psr/log` and `symfony/http-client-contracts`. `symfony/http-client`, or any other implementation of the contracts,
sends the requests.

## The key

Each host the application submits for has its own key: 8 to 128 letters, digits and hyphens. `Key::generate()` gives
one of 32 hexadecimal digits:

```sh
php -r 'require "vendor/autoload.php"; echo Phil\Indexnow\Key::generate()->value, "\n";'
```

The key is not a secret — anyone reads it in the key file — but it lives in the application's secrets or its
environment, so that a copy of the code does not submit for the site.

## Building the service

`IndexNow` takes the sites, a sender and, optionally, a PSR-3 logger:

```php
use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\Url\Url;

$indexNow = new IndexNow(
    [
        new Site('example.org', new Key($orgKey)),
        new Site('example.com', new Key($comKey, Url::fromString('https://example.com/fr/'.$comKey.'.txt'))),
    ],
    new HttpSubmissionSender($httpClient),
    $logger,
);
```

- **The sites** name each host and its key. Two sites on one host are refused: a host has one key.
- **The sender** sends each request. `HttpSubmissionSender` posts to the shared endpoint,
  `https://api.indexnow.org/indexnow`, unless another `https` endpoint is given, and waits ten seconds at most.
- **The logger** receives a line per request: the host, the count of addresses and the answer. Without it, nothing is
  logged.

`IndexNow` keeps the queue in memory between calls: one instance serves every request of a worker, and the same process
flushes it whenever the application chooses — see [Submitting](submitting.md#when-to-flush).

## Listening to the pages

`IndexNowListener` queues the page of each `PagePublished` and `PageRetired`. With Symfony's EventDispatcher:

```php
use Phil\Indexnow\IndexNowListener;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;

$dispatcher->addListener(PagePublished::class, $listener = new IndexNowListener($indexNow));
$dispatcher->addListener(PageRetired::class, $listener);
```

## Serving the key file

The engines read the key file before they trust the addresses. The application's route asks `keyFile()`, which
answers with the key when the host and the path are those of a site's key file, and null otherwise:

```php
$body = $indexNow->keyFile($request->getHost(), $request->getPathInfo());

return null === $body
    ? new Response('', 404)
    : new Response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
```
