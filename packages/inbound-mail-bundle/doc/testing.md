# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database, a mail server or a network. It covers addresses,
routes, the reading of `Authentication-Results` and the verdict for every alignment, reply addresses, the reply text in
English and French, the receiver's screening in each of its outcomes, the memory and filesystem stores under one
contract, the KeyManagement sealer, the console commands, the IMAP mailbox against a scripted server, the parsers of the
relay, Postmark, Mailgun and SES with their signatures, the consumer, the public suffix list, the thread subject,
`HelpdeskReplies` over phil/helpdesk-bundle in SQLite, and the bundle's
configuration down to a compiled container that receives a message. In the monorepo, Infection holds the package at
100 % of covered mutants.

Four fuzz targets, run by `phil-dev fuzz`, feed hostile input to the parsers: `authentication-results`, whose results
stay well formed and bounded, `reply-extractor`, whose reply is always the text or its beginning, `thread-subject`,
whose subject stays UTF-8 with its spaces collapsed, and `public-suffix-list`, whose suffixes and organizational
domains always end the domain.

## Testing a handler

Build the receiver with the memory store, a `MockClock` and the handler, then receive a raw message:

```php
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use Phil\MimeReader\MimeReader;
use Phil\UploadScan\FakeScanner;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;

$receiver = new InboundMailReceiver(
    new MimeReader(),
    new InMemoryRawMessageStore(),
    new Router([new Route('support', 'support@example.org', 'support')]),
    new ScreeningPolicy(['mx.example.org']),
    new ServiceLocator(['support' => static fn () => $handler]),
    new MockClock(),
    1_048_576,
    new FakeScanner(),
);

$receipt = $receiver->receive("From: ada@example.net\r\nAuthentication-Results: mx.example.org; dmarc=pass header.from=example.net\r\n\r\nHello", ['support@example.org']);
```

`FakeScanner` of phil/upload-scan finds the EICAR test string, so that a test can send an infected attachment.
