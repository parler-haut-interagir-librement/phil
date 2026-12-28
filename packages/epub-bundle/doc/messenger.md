# Messenger

```php
$bus->dispatch(new WriteEpub('story', '42', 'stories/42.epub'));
```

`WriteEpub` carries the name of a book source, an identifier and the path to keep the book under: no text, no personal
data, nothing heavy. The worker builds the book again from the application's records with the source, writes it and
keeps it, then dispatches `EpubStored` — the source, the identifier, the path, and where the storage keeps it — when an
event dispatcher is in the container.

| Failure | What Messenger does |
|---|---|
| `StorageFailed`, the library's `WriteFailed` | Retries it: a full disk, a storage out of reach may pass (`RecoverableMessageHandlingException`) |
| Any other exception of `phil/epub` or of the bundle — an unknown source, a book the library refuses, a font that cannot be embedded | Does not retry it (`UnrecoverableMessageHandlingException`) |

Route the message to an asynchronous transport like any other:

```yaml
framework:
    messenger:
        routing:
            Phil\EpubBundle\Application\Message\WriteEpub: async
```

## Running the worker

Building a long book takes time. Give `WriteEpub` a transport of its own when other messages share the worker, so that
a book never holds back the messages a user is waiting for, such as an email:

```yaml
framework:
    messenger:
        transports:
            epub: '%env(EPUB_TRANSPORT_DSN)%'
        routing:
            Phil\EpubBundle\Application\Message\WriteEpub: epub
```

```sh
php bin/console messenger:consume epub --time-limit=3600
```

A worker checks `--time-limit` between messages and never stops a book under way: set it longer than the slowest book,
so that a worker does not restart after nearly every message.

To write more books at once, run several workers on the transport, or one worker with
`messenger:consume --concurrency=N`. Books are the handlers `--concurrency` suits: each takes seconds or minutes, much
of it reading records and files. Since Symfony 8.2.0
([symfony/symfony#68459](https://github.com/symfony/symfony/pull/68459)), the parent process no longer flushes a child
that is inside a handler, so a long book no longer holds the parent and the other children until it ends; only a worker
that stops flushes every child, and waits for the one writing.

`--concurrency=N` makes the worker a parent that fetches the messages and hands each to one of at most N child
processes, each of which boots the whole application and opens its own connections: count up to N times the database
connections of one worker. The parent groups the messages by bus, transport and class, and runs the first message of
each group alone, to find out whether its handler works in batches; `EpubHandler` does not, so the messages of
`WriteEpub` are then spread over every child. What was learned lives in the parent's memory, and every restart learns
it again, the first book alone. So:

- **Books on a transport of their own.** A message that waits behind the first book after a restart, or behind a busy
  pool, waits for nothing it needs.
- **A second `messenger:consume` for what is urgent.** Its own transport, its own worker, without `--concurrency` when
  its handlers are short: the parent of a pool becomes the bottleneck for short messages.
- **`--time-limit` from the slowest book**, as above: the first book after each restart, alone, then stays a small
  share of the time.
- **`--memory-limit` for leaks.** A child that grows past it is stopped and replaced without learning the groups
  again; the parent checks the same limit against its own memory and, past it, stops the whole worker, which learns
  every group again when the process manager starts it.

## FrankenPHP's worker mode

An application that asks for books in requests served by FrankenPHP in worker mode, which keeps the kernel from one
request to the next, runs FrankenPHP 1.14.3 or later, a security release. Its notes list six flaws of FrankenPHP, three
medium and three low. One is in worker mode: on a file system that ignores case, a request for `/Index.php` ran the
worker script outside worker mode, without the `env` of its `worker` block. Two have no fix in the code and are avoided
by the installation: a document root on a FAT file system (GHSA-qvv6-x7vg-cj95), and the directory an embedded
application is extracted to, on a shared machine (GHSA-232x-8crf-5xq4). Release 1.14.2 fixed three others in worker
mode: the session ID of a request in the `SID` constant, the body read from `php://input` or the code run after the
handler could outlast the request. Two earlier flaws depend on the configuration. A `match` rule that sends requests to
a worker, in an application that routes on `PATH_INFO`, is open to GHSA-hg2f-3j3f-v3r3: declare the worker by its
`file`, without a `match` rule. A `root` of `php_server` built from a value of the client, such as `{query.tenant}`, is
open to GHSA-h69m-723r-5w86 and GHSA-629j-9g2w-m748: give `root` a fixed directory. A third, in `getenv()`, needs
OPcache's JIT, which is off by default (GHSA-2v8j-j26h-cpx5).

A worker never seeds `mt_rand()`, `rand()` or `shuffle()` again between requests: a value an outsider must not guess is
drawn with `random_int()` or `Random\Randomizer`. The bundle draws none of its values with those functions.
